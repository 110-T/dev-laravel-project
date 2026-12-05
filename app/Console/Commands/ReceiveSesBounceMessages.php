<?php

namespace App\Console\Commands;

use Aws\Exception\AwsException;
use Aws\Sqs\SqsClient;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

#[Signature('app:receive-ses-bounce-messages
    {--queue-url= : SQS キューURL（未指定時は SES_BOUNCE_SQS_QUEUE_URL）}
    {--wait-time=10 : ロングポーリングの待機秒数（0〜20）}')]
#[Description('SQS から SES バウンス通知メッセージを全件受信し、ファイルに書き出してからメッセージを削除する')]
class ReceiveSesBounceMessages extends Command
{
    public const string OUTPUT_DIRECTORY = 'ses-bounces';

    private const int MAX_NUMBER_OF_MESSAGES = 10;

    /**
     * Execute the console command.
     */
    public function handle(SqsClient $sqsClient): int
    {
        $queueUrl = (string) ($this->option('queue-url') ?: config('services.ses.bounce_queue_url'));
        $waitTimeSeconds = (int) $this->option('wait-time');

        if (blank($queueUrl)) {
            $this->error('キューURLが未設定です。SES_BOUNCE_SQS_QUEUE_URL を設定するか --queue-url を指定してください。');

            return self::FAILURE;
        }

        if ($waitTimeSeconds < 0 || $waitTimeSeconds > 20) {
            $this->error('--wait-time は 0〜20 の範囲で指定してください。');

            return self::FAILURE;
        }

        $savedCount = 0;

        /** @var array<string, true> $failedMessageIds */
        $failedMessageIds = [];

        try {
            while (true) {
                $result = $sqsClient->receiveMessage([
                    'QueueUrl' => $queueUrl,
                    'MaxNumberOfMessages' => self::MAX_NUMBER_OF_MESSAGES,
                    'WaitTimeSeconds' => $waitTimeSeconds,
                ]);

                /** @var array<int, array{MessageId: string, ReceiptHandle: string, Body: string}> $messages */
                $messages = $result->get('Messages') ?? [];

                if ($messages === []) {
                    break;
                }

                $hasNewMessage = false;

                foreach ($messages as $message) {
                    if (isset($failedMessageIds[$message['MessageId']])) {
                        continue;
                    }

                    $hasNewMessage = true;

                    $filePath = $this->writeMessageToFile($message);

                    if ($filePath === null) {
                        $failedMessageIds[$message['MessageId']] = true;
                        $this->error("ファイル書き出しに失敗したため削除しません。 MessageId: {$message['MessageId']}");

                        continue;
                    }

                    $sqsClient->deleteMessage([
                        'QueueUrl' => $queueUrl,
                        'ReceiptHandle' => $message['ReceiptHandle'],
                    ]);

                    $savedCount++;
                    $this->line("保存・削除しました: {$filePath}");
                }

                // 書き出しに失敗したメッセージしか返ってこない場合は無限ループを避けて終了する
                if (! $hasNewMessage) {
                    break;
                }
            }
        } catch (AwsException $exception) {
            $this->error('SQS の操作に失敗しました: '.($exception->getAwsErrorMessage() ?? $exception->getMessage()));

            return self::FAILURE;
        }

        $this->info("処理が完了しました。 保存件数: {$savedCount} / 失敗件数: ".count($failedMessageIds));

        return $failedMessageIds === [] ? self::SUCCESS : self::FAILURE;
    }

    /**
     * SQS メッセージ内の SES 通知をファイルに書き出し、保存先のパスを返す。失敗時は null。
     *
     * @param  array{MessageId: string, Body: string}  $message
     */
    private function writeMessageToFile(array $message): ?string
    {
        $content = $this->extractNotification($message['Body']);
        $notificationType = Str::slug((string) data_get(json_decode($content, true), 'notificationType', 'unknown'));

        $filePath = sprintf(
            '%s/%s_%s_%s.json',
            self::OUTPUT_DIRECTORY,
            now()->format('Ymd_His'),
            $notificationType,
            $message['MessageId'],
        );

        if (! Storage::disk('local')->put($filePath, $content)) {
            return null;
        }

        return Storage::disk('local')->path($filePath);
    }

    /**
     * SNS 経由のメッセージなら Message 部分（SES 通知本体）を取り出し、整形した JSON を返す。
     * JSON として解釈できない場合は本文をそのまま返す。
     */
    private function extractNotification(string $body): string
    {
        $decodedBody = json_decode($body, true);

        if (! is_array($decodedBody)) {
            return $body;
        }

        // SNS のエンベロープ（Raw message delivery 無効時）の場合は Message を展開する
        if (isset($decodedBody['Type'], $decodedBody['Message']) && is_string($decodedBody['Message'])) {
            $decodedMessage = json_decode($decodedBody['Message'], true);

            if (is_array($decodedMessage)) {
                $decodedBody = $decodedMessage;
            }
        }

        return json_encode($decodedBody, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}
