# depage-mail

**A small mail generator and sender.**

depage-mail builds a MIME message and hands it to `mail()`. It is what you use
when a full smtp client is more than the job needs: set the fields, chain the
calls, and send.

## Features

- **Chaining.** Every setter returns the mail, so a message is one expression.
- **Html and plain text.** `setHtmlText()` generates the plain text part from
  the html, so the message is readable in every client.
- **Attachments from a file or from a string.**
- **A tracker image.** `setTrackerImage()` appends a one pixel image before the
  closing `</body>`, which is what an open tracking needs.
- **Recipients are flexible.** A string, an array, or comma separated
  addresses; a display name is fine too.
- **`getEml()` and `getBody()`.** The whole message can be looked at before it
  goes out, which is what a test needs.
- **`sendLater()`.** Queues one subtask per recipient in a
  [depage/tasks](https://github.com/depage/depage-tasks) task, so a mail to a
  thousand addresses does not hold the request.

## Requirements

- **PHP >= 8.3** with the `mbstring` extension

`depage/tasks` is suggested, for `sendLater()`.

## Installation

```sh
composer require depage/mail
```

## Usage

A plain text mail:

```php
use Depage\Mail\Mail;

$mail = new Mail('from@example.com');

$mail
    ->setSubject('Hello')
    ->setRecipients('to@example.com')
    ->setText('plain text');

$success = $mail->send();
```

An html mail. The plain text part is generated from the html:

```php
$mail
    ->setSubject('Hello')
    ->setRecipients(['a@example.com', 'b@example.com'])
    ->setCC('cc@example.com')
    ->setHtmlText('<html><body><p>Dear friend,</p></body></html>');

$mail->send();
```

Recipients can be given three ways, and all of them can be mixed:

```php
$mail->setRecipients('to@example.com');
$mail->setRecipients(['a@example.com', 'b@example.com']);
$mail->setRecipients('a@example.com, b@example.com');
$mail->setRecipients('Frank <frank@example.com>');
```

Attachments:

```php
$mail->attachFile('/path/to/report.pdf', 'application/pdf');
$mail->attachStr($contents, 'text/plain', 'notes.txt');
```

`attachFile()` takes the name of the attachment from the file. The mimetype of
`attachFile()` defaults to `application/octet_stream`.

### The tracker image

```php
$mail->setHtmlText('<html><body><p>hi</p></body></html>');
$mail->setTrackerImage('https://example.com/open/abc.png');
```

The image is appended before the closing `</body>`, so the html needs one.
`getTracker()` returns the markup on its own.

### Looking at the message

```php
echo $mail->getSubject();
echo $mail->getRecipients();
echo $mail->getHeaders();
echo $mail->getBody();
echo $mail->getEml();          // the whole message, headers included
```

The subject is encoded, so an umlaut comes back as `=?UTF-8?B?...?=`.

### Sending later

```php
use Depage\Tasks\Task;

$task = Task::loadOrCreate($pdo, 'send-newsletter');

$mail->sendLater($task, 'a@example.com');
```

One subtask per recipient is added to the task, each of them sending to a
single address.

### Other headers

```php
$mail->setReplyTo('reply@example.com');
$mail->setReturnPath('bounce@example.com');
$mail->setBCC('bcc@example.com');
$mail->setListUnsubscribe('<mailto:unsubscribe@example.com>');
```

## Development

```sh
make test       # run the PHPUnit test suite
make cs         # check the code style
make compat     # check the PHP version compatibility
make doc        # generate the API documentation
```

## License (dual)

- GPL-2.0: <https://www.gnu.org/licenses/gpl-2.0.html>
- MIT: <https://opensource.org/licenses/MIT>