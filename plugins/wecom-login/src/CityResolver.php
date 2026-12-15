<?php

declare(strict_types=1);

namespace Blessing\WeCom;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

final class CityResolver
{
    public function __construct(private ?string $endpoint = null) {}

    public function endpoint(): string
    {
        return trim($this->endpoint ?? (string) env('WECOM_CITY_REVERSE_URL', ''));
    }

    public function resolve(array $local, array $online, mixed $english): ?array
    {
        $endpoint = $this->endpoint();
        $label = ChinaCity::beijingLabel($local) ?? $local['city'];
        if ($endpoint !== '') {
            $first = $this->reverse($endpoint, $local);
            if (!$first || $first !== $this->reverse($endpoint, $online)) {
                return null;
            }
            $online['city_key'] = $first['key'];
            if (!str_contains($label, $first['city'])) {
                $label = $label === '' ? $first['city'] : $first['city'].' · '.$label;
            }
        } elseif ($local['country'] === 'CN') {
            $first = ChinaCity::parent($local);
            $second = ChinaCity::parent($online);
            if ($local['city'] === '' || $online['city'] === '') {
                return null;
            }
            if ($first && $second) {
                if ($first !== $second) {
                    return null;
                }
                $online['city_key'] = $first;
                if ($first !== $label.'市' && !str_contains($label, $first)) {
                    $label = $first.' · '.$label;
                }
            } elseif (!is_string($english) || mb_strtolower(trim($english)) !== mb_strtolower($online['city'])) {
                return null;
            }
        }
        $online['city'] = $label;
        return $online;
    }

    private function reverse(string $endpoint, array $point): ?array
    {
        if (!str_starts_with($endpoint, 'https://')) {
            return null;
        }
        $params = ['lat' => round($point['latitude'], 4), 'lon' => round($point['longitude'], 4),
            'format' => 'jsonv2', 'addressdetails' => 1, 'accept-language' => 'en'];
        $key = 'wecom.city.'.hash_hmac('sha256', json_encode([$endpoint, $point['country'], $params]), (string) config('app.key'));
        return Cache::remember($key, 86400, function () use ($endpoint, $params, $point) {
            $response = Http::acceptJson()->connectTimeout(1)->timeout(2)->withoutRedirecting()->get($endpoint, $params);
            $address = $response->successful() ? $response->json('address') : null;
            if (!is_array($address) || strtoupper($address['country_code'] ?? '') !== $point['country']) {
                return null;
            }
            $city = $address['city'] ?? $address['town'] ?? $address['municipality'] ?? null;
            $region = $address['ISO3166-2-lvl4'] ?? $address['state'] ?? '';
            if (!is_string($city) || trim($city) === '' || !is_string($region)
                || mb_strlen($city) > 96 || preg_match('/[[:cntrl:]]/', $city)) {
                return null;
            }
            return ['city' => trim($city), 'key' => hash('sha256', json_encode([$point['country'], $region, trim($city)]))];
        });
    }
}
