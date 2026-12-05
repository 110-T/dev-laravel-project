<?php

namespace Tests\Feature;

use App\Console\Commands\SendSesTestMail;
use Aws\Command;
use Aws\Exception\AwsException;
use Aws\MockHandler;
use Aws\Result;
use Aws\Ses\SesClient;
use Tests\TestCase;

class SendSesTestMailTest extends TestCase
{
    private MockHandler $mockHandler;

    /** @var array<int, array<string, mixed>> */
    private array $sentParams = [];

    protected function setUp(): void
    {
        parent::setUp();

        config(['mail.from.address' => 'sender@example.com']);

        $this->mockHandler = new MockHandler;

        $this->app->instance(SesClient::class, new SesClient([
            'version' => '2010-12-01',
            'region' => 'ap-northeast-1',
            'credentials' => ['key' => 'dummy', 'secret' => 'dummy'],
            'handler' => function (Command $command, $request) {
                $this->sentParams[] = $command->toArray();

                return ($this->mockHandler)($command, $request);
            },
        ]));
    }

    public function test_sends_test_mail_to_given_address_via_ses(): void
    {
        $this->mockHandler->append(new Result(['MessageId' => 'test-message-id']));

        $this->artisan('app:send-ses-test-mail', ['to' => 'recipient@example.com'])
            ->expectsOutputToContain('MessageId: test-message-id')
            ->assertSuccessful();

        $this->assertCount(1, $this->sentParams);
        $this->assertSame('sender@example.com', $this->sentParams[0]['Source']);
        $this->assertSame(['recipient@example.com'], $this->sentParams[0]['Destination']['ToAddresses']);
        $this->assertSame(SendSesTestMail::BODY, $this->sentParams[0]['Message']['Body']['Text']['Data']);
        $this->assertSame('テストメールです', SendSesTestMail::BODY);
    }

    public function test_from_option_overrides_default_sender(): void
    {
        $this->mockHandler->append(new Result(['MessageId' => 'test-message-id']));

        $this->artisan('app:send-ses-test-mail', ['to' => 'recipient@example.com', '--from' => 'verified@example.com'])
            ->assertSuccessful();

        $this->assertSame('verified@example.com', $this->sentParams[0]['Source']);
    }

    public function test_fails_when_recipient_is_not_a_valid_email(): void
    {
        $this->artisan('app:send-ses-test-mail', ['to' => 'not-an-email'])
            ->assertFailed();

        $this->assertCount(0, $this->sentParams);
    }

    public function test_fails_gracefully_when_ses_returns_error(): void
    {
        $this->mockHandler->append(function (Command $command) {
            return new AwsException('Email address is not verified.', $command, [
                'message' => 'Email address is not verified.',
            ]);
        });

        $this->artisan('app:send-ses-test-mail', ['to' => 'recipient@example.com'])
            ->expectsOutputToContain('Email address is not verified.')
            ->assertFailed();
    }
}
