<?php

namespace App\Console\Commands;

use Aws\Exception\AwsException;
use Aws\Ses\SesClient;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;

#[Signature('app:send-ses-test-mail
    {to : 送信先メールアドレス}
    {--from= : 送信元メールアドレス（未指定時は MAIL_FROM_ADDRESS。SESで検証済みである必要があります）}')]
#[Description('AWS SDK for PHP を使って SES からテストメールを送信する')]
class SendSesTestMail extends Command
{
    public const string SUBJECT = 'SES テストメール';

    public const string BODY = 'テストメールです';

    /**
     * Execute the console command.
     */
    public function handle(SesClient $sesClient): int
    {
        $toAddress = (string) $this->argument('to');
        $fromAddress = (string) ($this->option('from') ?: config('mail.from.address'));

        $validator = Validator::make(
            ['to' => $toAddress, 'from' => $fromAddress],
            ['to' => ['required', 'email'], 'from' => ['required', 'email']],
        );

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $message) {
                $this->error($message);
            }

            return self::FAILURE;
        }

        try {
            $result = $sesClient->sendEmail([
                'Source' => $fromAddress,
                'Destination' => [
                    'ToAddresses' => [$toAddress],
                ],
                'Message' => [
                    'Subject' => [
                        'Data' => self::SUBJECT,
                        'Charset' => 'UTF-8',
                    ],
                    'Body' => [
                        'Text' => [
                            'Data' => self::BODY,
                            'Charset' => 'UTF-8',
                        ],
                    ],
                ],
            ]);
        } catch (AwsException $exception) {
            $this->error('SES へのメール送信に失敗しました: '.($exception->getAwsErrorMessage() ?? $exception->getMessage()));

            return self::FAILURE;
        }

        $this->info("テストメールを送信しました。 To: {$toAddress} / From: {$fromAddress}");
        $this->line('MessageId: '.$result->get('MessageId'));

        return self::SUCCESS;
    }
}
