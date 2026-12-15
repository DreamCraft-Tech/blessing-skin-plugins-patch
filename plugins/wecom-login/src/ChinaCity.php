<?php

declare(strict_types=1);

namespace Blessing\WeCom;

final class ChinaCity
{
    private const BEIJING = [
        'dongcheng' => '东城', 'xicheng' => '西城', 'chaoyang' => '朝阳',
        'fengtai' => '丰台', 'shijingshan' => '石景山', 'haidian' => '海淀',
        'mentougou' => '门头沟', 'fangshan' => '房山', 'tongzhou' => '通州',
        'shunyi' => '顺义', 'changping' => '昌平', 'daxing' => '大兴',
        'huairou' => '怀柔', 'pinggu' => '平谷', 'miyun' => '密云',
        'yanqing' => '延庆',
    ];

    // Old baselines contain only the displayed name and coordinates.
    public static function beijingLabel(array $point): ?string
    {
        if (($point['country'] ?? null) !== 'CN' || !is_string($point['city'] ?? null)
            || !is_numeric($point['latitude'] ?? null) || !is_numeric($point['longitude'] ?? null)
            || $point['latitude'] < 39.4 || $point['latitude'] > 41.1
            || $point['longitude'] < 115.4 || $point['longitude'] > 117.6) {
            return null;
        }

        $name = strtolower(preg_replace('/[\s,，·-]+/u', '', $point['city']) ?? '');
        $name = preg_replace('/^(?:北京市?|beijing(?:shi|city|municipality)?)|(?:北京市?|beijing)$/u', '', $name, -1, $matched);
        if ($matched && $name === '') {
            return '北京';
        }
        $district = preg_replace('/(?:区|district|qu)$/u', '', $name);
        $zh = self::BEIJING[$district] ?? $district;

        return in_array($zh, self::BEIJING, true) ? '北京市'.$zh.'区' : null;
    }

    public static function parent(array $point): ?string
    {
        if (($point['country'] ?? null) !== 'CN' || !is_string($point['city'] ?? null)) {
            return null;
        }
        if (self::beijingLabel($point) !== null) {
            return '北京市';
        }
        static $index;
        if ($index === null) {
            $index = json_decode(gzdecode(file_get_contents(__DIR__.'/../cities.json.gz')), true, 8, JSON_THROW_ON_ERROR);
        }
        $key = strtolower(preg_replace('/[\s-]+/u', '', $point['city']) ?? '');
        $key = preg_replace('/subdistrict$/', 'jiedao', $key);
        $key = preg_replace('/district$/', 'qu', $key);
        $key = preg_replace('/city$/', 'shi', $key);
        // Short city names may also occur as street names in other provinces.
        $suffix = preg_match('/^[a-z]+$/', $key) ? 'shi' : '市';
        $city = $index[$key] ?? $index[$key.$suffix] ?? null;
        if ($city === '北京市' && ($point['latitude'] < 39.4 || $point['latitude'] > 41.1
            || $point['longitude'] < 115.4 || $point['longitude'] > 117.6)) {
            return null;
        }
        return $city;
    }
}
