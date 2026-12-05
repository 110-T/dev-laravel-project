<?php

namespace App\Providers;

use Aws\Ses\SesClient;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(SesClient::class, function (): SesClient {
            $sesConfig = [
                'version' => '2010-12-01',
                'region' => config('services.ses.region'),
            ];

            // キー未設定時は SDK のデフォルト認証チェーン（IAM ロール等）に任せる
            if (filled(config('services.ses.key')) && filled(config('services.ses.secret'))) {
                $sesConfig['credentials'] = [
                    'key' => config('services.ses.key'),
                    'secret' => config('services.ses.secret'),
                ];
            }

            return new SesClient($sesConfig);
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        //
    }
}
