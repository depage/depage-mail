RM = rm -rf

all: test

test: vendor/bin/phpunit
	vendor/bin/phpunit --configuration Tests/PhpUnit.xml Tests/

vendor/bin/phpunit: composer.json
	composer install

clean:
	$(RM) vendor .phpunit.cache Tests/phpunit

.PHONY: all test clean