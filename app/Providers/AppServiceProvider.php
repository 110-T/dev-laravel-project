<?php

namespace App\Providers;

use Aws\Ses\SesClient;
use Aws\Sqs\SqsClient;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(SesClient::class, fn (): SesClient => new SesClient([
            'version' => '2010-12-01',
            ...$this->awsClientConfig(),
        ]));

        // $this->app->bind(SqsClient::class, fn (): SqsClient => new SqsClient([
            // 'version' => '2012-11-05',
            // ...$this->awsClientConfig(),
        // ]));
    }

    /**
     * AWS SDK クライアント共通のリージョン・認証情報設定。
     * キー未設定時は SDK のデフォルト認証チェーン（IAM ロール等）に任せる。
     *
     * @return array{region: string, credentials?: array{key: string, secret: string}}
     */
    private function awsClientConfig(): array
    {
        $clientConfig = ['region' => config('services.ses.region')];

        if (filled(config('services.ses.key')) && filled(config('services.ses.secret'))) {
            $clientConfig['credentials'] = [
                'key' => config('services.ses.key'),
                'secret' => config('services.ses.secret'),
            ];
        }

        return $clientConfig;
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        //
    }
}
