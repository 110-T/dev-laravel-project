<?php

namespace Tests\Feature;

use App\Console\Commands\ReceiveSesBounceMessages;
use Aws\Command;
use Aws\Exception\AwsException;
use Aws\MockHandler;
use Aws\Result;
use Aws\Sqs\SqsClient;
use GuzzleHttp\Promise\Create;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ReceiveSesBounceMessagesTest extends TestCase
{
    private const string QUEUE_URL = 'https://sqs.ap-northeast-1.amazonaws.com/123456789012/ses-bounce';

    private MockHandler $mockHandler;

    /** @var array<int, array{name: string, params: array<string, mixed>}> */
    private array $executedCommands = [];

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.ses.bounce_queue_url' => self::QUEUE_URL]);

        $this->mockHandler = new MockHandler;

        $this->app->instance(SqsClient::class, new SqsClient([
            'version' => '2012-11-05',
            'region' => 'ap-northeast-1',
            'credentials' => ['key' => 'dummy', 'secret' => 'dummy'],
            'handler' => function (Command $command, $request) {
                $this->executedCommands[] = ['name' => $command->getName(), 'params' => $command->toArray()];

                if ($command->getName() === 'DeleteMessage') {
                    return Create::promiseFor(new Result([]));
                }

                return ($this->mockHandler)($command, $request);
            },
        ]));
    }

    public function test_receives_all_messages_writes_files_and_deletes_them(): void
    {
        Storage::fake('local');

        $this->mockHandler->append(
            new Result(['Messages' => [
                $this->snsWrappedMessage('msg-1', 'receipt-1'),
                $this->snsWrappedMessage('msg-2', 'receipt-2'),
            ]]),
            new Result(['Messages' => [$this->snsWrappedMessage('msg-3', 'receipt-3')]]),
            new Result([]),
        );

        $this->artisan('app:receive-ses-bounce-messages')
            ->expectsOutputToContain('保存件数: 3 / 失敗件数: 0')
            ->assertSuccessful();

        $files = Storage::disk('local')->files(ReceiveSesBounceMessages::OUTPUT_DIRECTORY);
        $this->assertCount(3, $files);

        $savedNotification = json_decode(Storage::disk('local')->get($files[0]), true);
        $this->assertSame('Bounce', $savedNotification['notificationType']);
        $this->assertSame('bounce@example.com', $savedNotification['bounce']['bouncedRecipients'][0]['emailAddress']);
        $this->assertStringContainsString('_bounce_', $files[0]);

        $deletedReceiptHandles = collect($this->executedCommands)
            ->where('name', 'DeleteMessage')
            ->pluck('params.ReceiptHandle')
            ->all();
        $this->assertSame(['receipt-1', 'receipt-2', 'receipt-3'], $deletedReceiptHandles);

        $receiveCount = collect($this->executedCommands)->where('name', 'ReceiveMessage')->count();
        $this->assertSame(3, $receiveCount);
    }

    public function test_writes_raw_delivery_message_as_is(): void
    {
        Storage::fake('local');

        $this->mockHandler->append(
            new Result(['Messages' => [[
                'MessageId' => 'msg-raw',
                'ReceiptHandle' => 'receipt-raw',
                'Body' => json_encode($this->bounceNotification()),
            ]]]),
            new Result([]),
        );

        $this->artisan('app:receive-ses-bounce-messages')->assertSuccessful();

        $files = Storage::disk('local')->files(ReceiveSesBounceMessages::OUTPUT_DIRECTORY);
        $this->assertCount(1, $files);
        $this->assertSame('Bounce', json_decode(Storage::disk('local')->get($files[0]), true)['notificationType']);
    }

    public function test_does_not_delete_message_when_file_write_fails(): void
    {
        $failingDisk = $this->mock(Filesystem::class);
        $failingDisk->shouldReceive('put')->andReturnFalse();
        Storage::shouldReceive('disk')->with('local')->andReturn($failingDisk);

        $this->mockHandler->append(
            new Result(['Messages' => [$this->snsWrappedMessage('msg-1', 'receipt-1')]]),
            new Result(['Messages' => [$this->snsWrappedMessage('msg-1', 'receipt-1-retry')]]),
        );

        $this->artisan('app:receive-ses-bounce-messages')
            ->expectsOutputToContain('ファイル書き出しに失敗したため削除しません。 MessageId: msg-1')
            ->assertFailed();

        $this->assertSame(0, collect($this->executedCommands)->where('name', 'DeleteMessage')->count());
    }

    public function test_fails_when_queue_url_is_not_configured(): void
    {
        config(['services.ses.bounce_queue_url' => null]);

        $this->artisan('app:receive-ses-bounce-messages')->assertFailed();

        $this->assertSame([], $this->executedCommands);
    }

    public function test_queue_url_option_overrides_config(): void
    {
        Storage::fake('local');

        $this->mockHandler->append(new Result([]));

        $this->artisan('app:receive-ses-bounce-messages', ['--queue-url' => 'https://sqs.example.com/other'])
            ->assertSuccessful();

        $this->assertSame('https://sqs.example.com/other', $this->executedCommands[0]['params']['QueueUrl']);
    }

    public function test_fails_gracefully_when_sqs_returns_error(): void
    {
        $this->mockHandler->append(fn (Command $command) => new AwsException('Access denied.', $command, [
            'message' => 'Access denied.',
        ]));

        $this->artisan('app:receive-ses-bounce-messages')
            ->expectsOutputToContain('Access denied.')
            ->assertFailed();
    }

    /**
     * @return array{MessageId: string, ReceiptHandle: string, Body: string}
     */
    private function snsWrappedMessage(string $messageId, string $receiptHandle): array
    {
        return [
            'MessageId' => $messageId,
            'ReceiptHandle' => $receiptHandle,
            'Body' => json_encode([
                'Type' => 'Notification',
                'MessageId' => 'sns-'.$messageId,
                'TopicArn' => 'arn:aws:sns:ap-northeast-1:123456789012:ses-bounce',
                'Message' => json_encode($this->bounceNotification()),
            ]),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function bounceNotification(): array
    {
        return [
            'notificationType' => 'Bounce',
            'bounce' => [
                'bounceType' => 'Permanent',
                'bounceSubType' => 'General',
                'bouncedRecipients' => [['emailAddress' => 'bounce@example.com']],
            ],
            'mail' => ['messageId' => 'ses-message-id'],
        ];
    }
}
