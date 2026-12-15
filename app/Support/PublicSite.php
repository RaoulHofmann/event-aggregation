<?php

namespace App\Support;

class PublicSite
{
    public static function url(string $path = ''): string
    {
        return rtrim(config('public-site.url'), '/').'/'.ltrim($path, '/');
    }

    public static function webApplication(): array
    {
        return [
            '@context' => 'https://schema.org',
            '@type' => 'WebApplication',
            '@id' => self::url().'#application',
            'name' => 'EventJunction',
            'url' => self::url(),
            'description' => config('public-site.pages.home.description'),
            'image' => self::url('eventjunction-social.png'),
            'applicationCategory' => 'BusinessApplication',
            'operatingSystem' => 'Web',
            'isAccessibleForFree' => true,
            'offers' => ['@type' => 'Offer', 'price' => 0, 'priceCurrency' => 'AUD', 'url' => self::url('pricing')],
        ];
    }

    public static function website(): array
    {
        return [
            '@context' => 'https://schema.org',
            '@type' => 'WebSite',
            '@id' => self::url().'#website',
            'name' => 'EventJunction',
            'url' => self::url(),
            'inLanguage' => 'en-AU',
            'publisher' => self::organization(),
        ];
    }

    public static function organization(): array
    {
        return [
            '@type' => 'Organization',
            '@id' => self::url().'#organization',
            'name' => 'EventJunction',
            'url' => self::url(),
            'logo' => self::url('apple-touch-icon.png'),
        ];
    }
}
