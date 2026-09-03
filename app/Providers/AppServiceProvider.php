<?php

namespace App\Providers;

use App\Services\CreditCardImport\AeonCreditCardCsvParser;
use App\Services\CreditCardImport\CreditCardCsvParserRegistry;
use App\Services\CreditCardImport\MerchantNormalizers\MerchantNormalizerRegistry;
use App\Services\CreditCardImport\MerchantNormalizers\OricoMerchantNormalizer;
use App\Services\CreditCardImport\MerchantNormalizers\RakutenMerchantNormalizer;
use App\Services\CreditCardImport\OricoCreditCardCsvParser;
use App\Services\CreditCardImport\RakutenCreditCardCsvParser;
use App\Services\CreditCardImport\SaisonCreditCardCsvParser;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(CreditCardCsvParserRegistry::class, function () {
            return new CreditCardCsvParserRegistry([
                $this->app->make(OricoCreditCardCsvParser::class),
                $this->app->make(AeonCreditCardCsvParser::class),
                $this->app->make(RakutenCreditCardCsvParser::class),
                $this->app->make(SaisonCreditCardCsvParser::class),
            ]);
        });

        $this->app->singleton(MerchantNormalizerRegistry::class, function () {
            return new MerchantNormalizerRegistry([
                $this->app->make(RakutenMerchantNormalizer::class),
                $this->app->make(OricoMerchantNormalizer::class),
            ]);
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
