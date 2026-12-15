<?php

declare(strict_types=1);

use Blessing\WeCom\CityResolver;
use Blessing\WeCom\IpLocation;
use Blessing\WeCom\NotificationPolicy;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

final class CityResolverTest extends Tests\TestCase
{
    private const BJ = ['country' => 'CN', 'latitude' => 39.95, 'longitude' => 116.35];
    private const UK = ['country' => 'GB', 'latitude' => 51.51, 'longitude' => -0.09];

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Http::preventStrayRequests();
    }

    private function sends(array $before, array $after): bool
    {
        $geo = Mockery::mock(IpLocation::class);
        $geo->shouldReceive('verified')->once()->andReturn($after);
        $this->app->instance(IpLocation::class, $geo);
        $binding = (object) ['notification_mode' => 'relaxed', 'notification_baseline' => json_encode($before)];
        return app(NotificationPolicy::class)->decide($binding, '8.8.8.8')['send'];
    }

    public function testBeijingDistrictsAndLegacyBaseline(): void
    {
        $resolver = new CityResolver('');
        $point = $resolver->resolve(self::BJ + ['city' => '东城区'], self::BJ + ['city' => 'Haidian District'], 'Dongcheng');
        self::assertSame('北京市东城区', $point['city']);
        self::assertFalse($this->sends(self::BJ + ['city' => '海淀区'], $point));
        $street = $resolver->resolve(self::BJ + ['city' => '中关村街道'], self::BJ + ['city' => 'Beijing'], null);
        self::assertSame('北京市', $street['city_key']);
        self::assertNull($resolver->resolve(self::BJ + ['city' => '海淀区'], self::BJ + ['city' => 'Tianjin'], null));
    }

    public function testDifferentCitiesAndAmbiguousStreets(): void
    {
        $resolver = new CityResolver('');
        $gz = ['country' => 'CN', 'latitude' => 23.13, 'longitude' => 113.26];
        $point = $resolver->resolve($gz + ['city' => '天河区'], $gz + ['city' => 'Guangzhou'], 'Tianhe');
        self::assertFalse($this->sends($gz + ['city' => '越秀区'], $point));
        self::assertNull($resolver->resolve($gz + ['city' => '人民路街道'], $gz + ['city' => 'Guangzhou'], null));
        self::assertNull($resolver->resolve($gz + ['city' => '天河区'], $gz + ['city' => '深圳市'], null));
    }

    public function testMunicipalityAndEnglishCityName(): void
    {
        $sh = ['country' => 'CN', 'latitude' => 31.23, 'longitude' => 121.47];
        $point = (new CityResolver(''))->resolve($sh + ['city' => '浦东新区'], $sh + ['city' => 'Shanghai'], 'Pudong');
        self::assertSame('上海市', $point['city_key']);
        self::assertFalse($this->sends($sh + ['city' => '黄浦区'], $point));
    }

    public function testGlobalStreetAndBoroughUseCityAndRegion(): void
    {
        $resolver = new CityResolver('https://geo.example.test/reverse');
        $address = ['country_code' => 'gb', 'state' => 'England', 'city' => 'London'];
        Http::fakeSequence()->push(['address' => $address + ['road' => 'Fleet Street']])
            ->push(['address' => $address + ['suburb' => 'Soho']])
            ->push(['address' => array_replace($address, ['city' => 'Reading'])]);
        $local = self::UK + ['city' => 'Fleet Street'];
        $remote = ['longitude' => -0.13, 'city' => 'Soho'] + self::UK;
        $first = $resolver->resolve($local, $remote, null);
        $second = $resolver->resolve($remote, $local, null);
        self::assertSame('London · Fleet Street', $first['city']);
        self::assertFalse($this->sends($first, $second));
        $other = ['longitude' => -0.97, 'city' => 'Reading'] + self::UK;
        self::assertTrue($this->sends($first, $resolver->resolve($other, $other, null)));
        self::assertNull($resolver->resolve($local, $other, null));
        Http::assertSentCount(3);
    }

    public function testUnconfirmedCityFailsClosed(): void
    {
        Http::fakeSequence()->push(['address' => ['country_code' => 'gb', 'road' => 'High Street']])
            ->push(['address' => ['country_code' => 'us', 'city' => 'London']])->pushStatus(503);
        $resolver = new CityResolver('https://geo.example.test/reverse');
        $local = self::UK + ['city' => 'High Street'];
        for ($i = 0; $i < 3; $i++) {
            self::assertNull($resolver->resolve($local, $local, null));
        }
    }
}
