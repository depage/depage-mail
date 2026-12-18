<?php

require_once(__DIR__ . '/../Mail.php');

use Depage\Mail\Mail;

// {{{ MailTestClass
/**
 * Input is abstract, so we need this test class to instantiate it.
 **/
class MailTestClass extends Mail
{
    public function __construct($sender)
    {
        parent::__construct($sender);

        $this->mailFunction = array($this, "mailStub");
    }

    public function mailStub()
    {
        return func_get_args();
    }

    public function wordwrapTest($string, $width = 75, $forceCut = false)
    {
        return $this->wordwrap($string, $width, $forceCut);
    }

    public function stripTagsTest($string)
    {
        return $this->stripTags($string);
    }

    public function normalizeLineEndingsTest($string)
    {
        return $this->normalizeLineEndings($string);
    }

    public function setEol($eol)
    {
        $this->eol = $eol;
    }
}
// }}}

// {{{ MailTest
/**
 * General tests for the mail class.
 *
 * The tests that look at the generated eml need the mailparse extension to
 * parse it back. Mail.php itself does not use mailparse, so the suite is
 * split: the tests that only build a mail always run, the ones that parse
 * the result skip themselves when the extension is missing.
 *
 * Additionally, structural tests (MIME type, boundaries, part content) are
 * verified via simple string/regex checks that work without mailparse.
 **/
class MailTest extends \PHPUnit\Framework\TestCase
{
    private MailTestClass $mail;

    // {{{ setUp()
    public function setUp():void
    {
        $this->mail     = new MailTestClass("sender@domain.com");
    }
    // }}}
    // {{{ requireMailparse()
    /**
     * @brief requireMailparse
     *
     * skips the test when the mailparse extension is not installed, so that
     * a missing extension does not turn into a failing suite
     **/
    protected function requireMailparse(): void
    {
        if (!extension_loaded('mailparse')) {
            $this->markTestSkipped('the mailparse extension is not installed');
        }
    }
    // }}}

    // {{{ parseMailParts()
    public function parseMailParts($eml)
    {
        $mailparse = mailparse_msg_create();
        mailparse_msg_parse($mailparse, $eml);

        $structure = mailparse_msg_get_structure($mailparse);
        $parts = array();

        foreach ($structure as $partId) {
            $part = mailparse_msg_get_part($mailparse, $partId);
            $parts[$partId] = mailparse_msg_get_part_data($part);
        }

        return $parts;
    }
    // }}}
    // {{{ getBodyForPart()
    public function getBodyForPart($eml, $part)
    {
        $parts = $this->parseMailParts($eml);

        $start = $parts[$part]['starting-pos-body'];
        $end = $parts[$part]['ending-pos-body'];
        $body = substr($eml, $start, $end - $start);
        $encodingType = $parts[$part]['transfer-encoding'];

        if (strtolower($encodingType) == 'base64') {
            return base64_decode($body);
        } elseif (strtolower($encodingType) == 'quoted-printable') {
            return quoted_printable_decode($body);
        } else {
            return $body;
        }
    }
    // }}}

    // {{{ getBoundary()
    /**
     * @brief Extracts the boundary from the Content-Type header
     **/
    protected function getBoundary($eml): string
    {
        if (preg_match('/boundary="([^"]+)"/', $eml, $m)) {
            return $m[1];
        }
        return '';
    }
    // }}}
    // {{{ extractPartBody()
    /**
     * @brief Extracts the body of a MIME part by its Content-Type, without mailparse
     *
     * Returns the decoded body of the first part matching the given content type.
     **/
    protected function extractPartBody($eml, string $contentType): ?string
    {
        $boundary = $this->getBoundary($eml);
        if ($boundary === '') {
            return null;
        }

        // Split body by boundary
        $bodyStart = strpos($eml, "\n\n");
        if ($bodyStart === false) {
            return null;
        }
        $body = substr($eml, $bodyStart + 2);

        $parts = explode("--$boundary", $body);

        foreach ($parts as $part) {
            $part = ltrim($part, "\r\n");
            // Skip preamble (before first boundary) and closing boundary
            if ($part === '' || strpos($part, '--') === 0) {
                continue;
            }
            // Skip preamble text (first part before any Content- header)
            if (stripos($part, 'Content-') !== 0 && stripos($part, 'content-') !== 0) {
                continue;
            }

            // Split headers from body
            $headerEnd = strpos($part, "\n\n");
            if ($headerEnd === false) {
                continue;
            }

            $headers = substr($part, 0, $headerEnd);
            $partBody = substr($part, $headerEnd + 2);

            // Remove trailing boundary marker
            $partBody = preg_replace('/\r?\n--$\r?\n/', '', $partBody);

            if (stripos($headers, $contentType) !== false) {
                // Decode quoted-printable if needed
                if (stripos($headers, 'quoted-printable') !== false) {
                    $partBody = quoted_printable_decode($partBody);
                }
                return $partBody;
            }
        }

        return null;
    }
    // }}}

    // {{{ testSubject()
    public function testSubject()
    {
        $this->mail->setSubject("my new subject: äöüß");

        $this->assertEquals("=?UTF-8?B?bXkgbmV3IHN1YmplY3Q6IMOkw7bDvMOf?=", $this->mail->getSubject());
    }
    // }}}
    // {{{ testRecients()
    public function testRecients()
    {
        $this->mail->setRecipients("recipient1@domain.com");

        $this->assertEquals("recipient1@domain.com", $this->mail->getRecipients());
    }
    // }}}
    // {{{ testRecientsArray()
    public function testRecientsArray()
    {
        $this->mail->setRecipients(array(
            "recipient1@domain.com",
            "recipient2@domain.com",
        ));

        $this->assertEquals("recipient1@domain.com,recipient2@domain.com", $this->mail->getRecipients());
    }
    // }}}
    // {{{ testCC()
    public function testCC()
    {
        $this->mail->setCC("cc@domain.com");

        $this->assertMatchesRegularExpression("/^CC: cc@domain.com$/m", $this->mail->getHeaders());

        $this->requireMailparse();
        $parts = $this->parseMailParts($this->mail->getEml());
        $this->assertEquals("cc@domain.com", $parts[1]['headers']['cc']);
    }
    // }}}
    // {{{ testBCC()
    public function testBCC()
    {
        $this->mail->setBCC("bcc@domain.com");

        $this->assertMatchesRegularExpression("/^BCC: bcc@domain.com$/m", $this->mail->getHeaders());

        $this->requireMailparse();
        $parts = $this->parseMailParts($this->mail->getEml());
        $this->assertEquals("bcc@domain.com", $parts[1]['headers']['bcc']);
    }
    // }}}
    // {{{ testReplyTo()
    public function testReplyTo()
    {
        $this->mail->setReplyTo("reply@domain.com");

        $this->assertMatchesRegularExpression("/^Reply-To: reply@domain.com$/m", $this->mail->getHeaders());

        $this->requireMailparse();
        $parts = $this->parseMailParts($this->mail->getEml());
        $this->assertEquals("reply@domain.com", $parts[1]['headers']['reply-to']);
    }
    // }}}
    // {{{ testListUnsubscribe()
    public function testListUnsubscribe()
    {
        $this->mail->setListUnsubscribe("<mailto:unsubscribe@domain.com?subject=unsubscribe>");

        $this->assertMatchesRegularExpression("/^List-Unsubscribe: <mailto:unsubscribe@domain.com\?subject=unsubscribe>$/m", $this->mail->getHeaders());

        $this->requireMailparse();
        $parts = $this->parseMailParts($this->mail->getEml());
        $this->assertEquals("<mailto:unsubscribe@domain.com?subject=unsubscribe>", $parts[1]['headers']['list-unsubscribe']);
    }
    // }}}
    // {{{ testPlainText()
    public function testPlainText()
    {
        $this->mail->setText("This is the text with a text line longer than the maximum text width of 75 characters\nSpecial Chars: äöüß");

        $eml = $this->mail->getEml();

        // Text-only email: no multipart, no boundary
        $this->assertStringContainsString("Content-type: text/plain", $eml);
        $this->assertStringContainsString("quoted-printable", $eml);
        $this->assertStringNotContainsString("multipart", $eml);

        // The body should be the quoted-printable encoded text
        $bodyStart = strpos($eml, "\n\n");
        $body = substr($eml, $bodyStart + 2);
        $decoded = quoted_printable_decode($body);
        $this->assertEquals("This is the text with a text line longer than the maximum text width of 75\ncharacters\nSpecial Chars: äöüß", rtrim($decoded));

        $this->requireMailparse();
        $mailBody = $this->getBodyForPart($eml, '1');
        $this->assertEquals("This is the text with a text line longer than the maximum text width of 75\ncharacters\nSpecial Chars: äöüß\n", $mailBody);
    }
    // }}}
    // {{{ testHtmlText
    public function testHtmlText()
    {
        $this->mail->setHtmlText("<p>This is the text with a text line longer than the maximum text width of 75 characters</p>\n<p>Special Chars: äöüß</p>");

        $eml = $this->mail->getEml();
        $boundary = $this->getBoundary($eml);

        // Verify flat multipart/alternative structure (no nested multipart/mixed)
        $this->assertStringContainsString("multipart/alternative", $eml);
        $this->assertStringNotContainsString("multipart/mixed", $eml);

        // Verify both parts are present
        $this->assertStringContainsString("text/plain", $eml);
        $this->assertStringContainsString("text/html", $eml);

        // Extract and verify parts
        $plainText = $this->extractPartBody($eml, "text/plain");
        $htmlText = $this->extractPartBody($eml, "text/html");

        $this->assertNotNull($plainText);
        $this->assertNotNull($htmlText);
        $this->assertEquals("This is the text with a text line longer than the maximum text width of 75\ncharacters\nSpecial Chars: äöüß\n", rtrim($plainText, "\n") . "\n");
        $this->assertEquals("<p>This is the text with a text line longer than the maximum text width of\n75 characters</p>\n<p>Special Chars: äöüß</p>", rtrim($htmlText, "\n"));

        // Verify boundary does not end with = (QP soft-break fix)
        $this->assertStringNotContainsString("=\r\n--$boundary", $eml);
        $this->assertDoesNotMatchRegularExpression('/--' . preg_quote($boundary, '/') . "=\r?\n/", $eml);

        $this->requireMailparse();
        $parts = $this->parseMailParts($eml);

        // With flat multipart/alternative:
        //   part 1   = multipart/alternative container
        //   part 1.1 = text/plain
        //   part 1.2 = text/html
        $mailPlain = $this->getBodyForPart($eml, '1.1');
        $mailHtml = $this->getBodyForPart($eml, '1.2');

        $this->assertEquals("text/plain; charset=\"UTF-8\"", $parts['1.1']['headers']['content-type']);
        $this->assertEquals("This is the text with a text line longer than the maximum text width of 75\ncharacters\nSpecial Chars: äöüß\n", $mailPlain);

        $this->assertEquals("text/html; charset=\"UTF-8\"", $parts['1.2']['headers']['content-type']);
        $this->assertEquals("<p>This is the text with a text line longer than the maximum text width of\n75 characters</p>\n<p>Special Chars: äöüß</p>", $mailHtml);
    }
    // }}}
    // {{{ testAttachString
    public function testAttachString()
    {
        $this->requireMailparse();

        $this->mail->attachStr("Special Chars: äöüß", "text/plain");

        $eml = $this->mail->getEml();
        $parts = $this->parseMailParts($eml);

        $attachment = $this->getBodyForPart($eml, '1.2');

        $this->assertEquals("text/plain", $parts['1.2']['headers']['content-type']);
        $this->assertEquals("Special Chars: äöüß", $attachment);
    }
    // }}}
    // {{{ testAttachFile
    public function testAttachFile()
    {
        $this->requireMailparse();

        $filename = __FILE__;

        $this->mail->attachFile($filename);

        $eml = $this->mail->getEml();
        $parts = $this->parseMailParts($eml);

        $attachment = $this->getBodyForPart($eml, '1.2');

        $this->assertEquals("application/octet_stream", $parts['1.2']['headers']['content-type']);
        $this->assertEquals("attachement; filename=\"" . basename($filename) . "\"", $parts['1.2']['headers']['content-disposition']);
        $this->assertStringEqualsFile($filename, $attachment);
    }
    // }}}
    // {{{ testBoundaryNoTrailingEquals()
    /**
     * @brief Verify that boundaries do not end with =
     *
     * A trailing = on a boundary line creates a quoted-printable soft line
     * break (=\r\n), which can cause mail relays to corrupt the MIME structure.
     * Only applies to multipart emails (with HTML or attachments).
     **/
    public function testBoundaryNoTrailingEquals()
    {
        // Set up a multipart email (with HTML)
        $this->mail->setHtmlText("<p>Test</p>");
        $eml = $this->mail->getEml();
        $boundary = $this->getBoundary($eml);

        $this->assertNotEmpty($boundary, "No boundary found in multipart EML");
        $this->assertNotEquals(
            '=',
            substr($boundary, -1),
            "Boundary must not end with '=' (QP soft-break risk)"
        );
    }
    // }}}
    // {{{ testWakeupStripsTrailingEquals()
    /**
     * @brief Verify that __wakeup strips trailing = from boundaries
     *
     * Old serialized data may contain boundaries with a trailing "=" that
     * creates a QP soft line break. The __wakeup method must strip it.
     **/
    public function testWakeupStripsTrailingEquals()
    {
        // Create a fresh mail and manually set boundaries with trailing =
        // (simulating old serialized data)
        $mail = new \Depage\Mail\Mail("sender@domain.com");

        $ref = new ReflectionClass($mail);
        $bProp = $ref->getProperty("boundary");
        $b2Prop = $ref->getProperty("boundary2");

        $bProp->setValue($mail, "depage-att=abc123=");
        $b2Prop->setValue($mail, "depage-mail=def456=");

        // Serialize and unserialize to trigger __wakeup
        $serialized = serialize($mail);
        $unserialized = unserialize($serialized);

        $boundary = $bProp->getValue($unserialized);
        $boundary2 = $b2Prop->getValue($unserialized);

        $this->assertNotEquals("=", substr($boundary, -1), "__wakeup must strip trailing '=' from boundary");
        $this->assertNotEquals("=", substr($boundary2, -1), "__wakeup must strip trailing '=' from boundary2");
        $this->assertStringContainsString("depage-att=", $boundary, "__wakeup must preserve '=' inside the prefix");
        $this->assertStringContainsString("depage-mail=", $boundary2, "__wakeup must preserve '=' inside the prefix");
    }
    // }}}
    // {{{ testWorwrap
    public function testWordwrap()
    {
        $wrapped1 = $this->mail->wordwrapTest("This is a text", 7);
        $wrapped2 = $this->mail->wordwrapTest("ThisIsALongWord", 8);
        $wrapped3 = $this->mail->wordwrapTest("ThisIsALongWord", 8, true);
        $wrapped4 = $this->mail->wordwrapTest("ThisIsALongWord", 0, true);

        $this->mail->setEol("\r\n");
        $wrapped5 = $this->mail->wordwrapTest("This is a text", 7);

        $this->assertEquals("This is\na text", $wrapped1);
        $this->assertEquals("ThisIsALongWord", $wrapped2);
        $this->assertEquals("ThisIsAL\nongWord", $wrapped3);
        $this->assertEquals("ThisIsALongWord", $wrapped4);
        $this->assertEquals("This is\r\na text", $wrapped5);
    }
    // }}}
    // {{{ testStripTags
    public function testStripTags()
    {
        $stripped1 = $this->mail->stripTagsTest("Te<p>Text</p>st");
        $stripped2 = $this->mail->stripTagsTest("Te<style>Text</style>st");
        $stripped3 = $this->mail->stripTagsTest("Te<object>Text</object>st");
        $stripped4 = $this->mail->stripTagsTest("Te<embed>Text</embed>st");
        $stripped5 = $this->mail->stripTagsTest("Te<applet>Text</applet>st");
        $stripped6 = $this->mail->stripTagsTest("Te<noframes>Text</noframes>st");
        $stripped7 = $this->mail->stripTagsTest("Te<noembed>Text</noembed>st");
        $stripped8 = $this->mail->stripTagsTest("Te<script>Text</script>st");

        $this->assertEquals("TeTextst", $stripped1);
        $this->assertEquals("Test", $stripped2);
        $this->assertEquals("Test", $stripped3);
        $this->assertEquals("Test", $stripped4);
        $this->assertEquals("Test", $stripped5);
        $this->assertEquals("Test", $stripped6);
        $this->assertEquals("Test", $stripped7);
        $this->assertEquals("Test", $stripped8);
        $this->assertEquals("Test", $stripped8);
    }
    // }}}
    // {{{ testNormalizeLineEndings
    public function testNormalizeLineEndings()
    {
        $this->mail->setEol("\n");
        $normalized1 = $this->mail->normalizeLineEndingsTest("This\r\nis\ra\ntext");

        $this->mail->setEol("\r");
        $normalized2 = $this->mail->normalizeLineEndingsTest("This\r\nis\ra\ntext");

        $this->mail->setEol("\r\n");
        $normalized3 = $this->mail->normalizeLineEndingsTest("This\r\nis\ra\ntext");

        $this->assertEquals("This\nis\na\ntext", $normalized1, "failed for \\n");
        $this->assertEquals("This\ris\ra\rtext", $normalized2, "failed for \\r");
        $this->assertEquals("This\r\nis\r\na\r\ntext", $normalized3, "failed for \\r\\n");
    }
    // }}}
    // {{{ testSend
    public function testSend()
    {
        $this->mail
            ->setSubject("Subject")
            ->setText("Text");

        $results = $this->mail->send("recipient@domain.com");

        $this->assertEquals("recipient@domain.com", $results[0]);
        $this->assertEquals("=?UTF-8?B?U3ViamVjdA==?=", $results[1]);
        $this->assertEquals("Text\n", $results[2]);
        $this->assertEquals("From: sender@domain.com\nReturn-Path: sender@domain.com\nX-Mailer: depage-mail (" . $this->mail->getVersion() . ")\nContent-type: text/plain; charset=UTF-8\nContent-transfer-encoding: quoted-printable", $results[3]);
    }
    // }}}
}

/* vim:set ft=php sw=4 sts=4 fdm=marker et : */
