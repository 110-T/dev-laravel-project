<?php

namespace App\Console\Commands;

use Aws\Sqs\SqsClient;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class ReceiveSesBounceMessages extends Command
{
    const BATCH_NAME = 'メール';
    const BATCH_ID = '999999';

    const MAX_NUMBER_OF_MESSAGES = 10;
    const WAIT_TIME_SECONDS = 20;
    const VISIBILITY_TIMEOUT = 300;

    /** @var string */
    protected $signature = 'app:receive-ses-bounce-messages';

    /** @var string */
    protected $description = '検証用';

    public $stackTrace = [];

    /**
     * バッチの処理
     */
    public function handle()
    {
        // バッチ起動開始日時取得
        $startDate = date('Y-m-d H:i:s');

        $savedCount = 0;

        /** @var array<string, true> $failedMessageIds */
        $failedMessageIds = [];

        try {

            $sqsClient = $this->createSqsClient();

            while (true) {
                $result = $sqsClient->receiveMessage([
                    'QueueUrl' => config('services.sqs.bounce_queue_url'),
                    'MaxNumberOfMessages' => self::MAX_NUMBER_OF_MESSAGES,
                    'WaitTimeSeconds' => self::WAIT_TIME_SECONDS,
                    'VisibilityTimeout' => self::VISIBILITY_TIMEOUT,
                ]);

                Log::info('AWSResult: '.print_r($result, true));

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

                    $content = $message['Body'];

                    Log::info($content);

                    $sqsClient->deleteMessage([
                        'QueueUrl' => config('services.sqs.bounce_queue_url'),
                        'ReceiptHandle' => $message['ReceiptHandle'],
                    ]);

                    $savedCount++;
                    Log::info("登録しました: {$message['MessageId']}");
                }

                // 書き出しに失敗したメッセージしか返ってこない場合は無限ループを避けて終了する
                if (! $hasNewMessage) {
                    break;
                }
            }
            $result = 'success';
        } catch (\Exception $e) {
            $this->log('error', 'エラー発生');
            Log::error($e);
            $result = 'failure';
        }

        $this->info("処理が完了しました。 保存件数: {$savedCount} / 失敗件数: ".count($failedMessageIds));

        return $result;
    }

    private function createSqsClient(): SqsClient
    {
        $clientConfig = ['region' => config('services.sqs.region')];

        if (filled(config('services.sqs.key')) && filled(config('services.sqs.secret'))) {
            $clientConfig['credentials'] = [
                'key' => config('services.sqs.key'),
                'secret' => config('services.sqs.secret'),
            ];
        }

        return new SqsClient([
            'version' => 'latest',
            ...$clientConfig,
        ]);
    }

    /**
     * @param string $level
     * @param string $logText
     */
    public function log($level, $logText)
    {
        $time = date('Y-m-d H:i:s');
        Log::$level($logText);
        $this->stackTrace[] = "[{$time}]{$level}: {$logText}";
    }

}
