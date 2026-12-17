<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Hoe een meetwaarde zich verhoudt tot de grenzen van het lokaal.
 * Warning/Outside = bovenkant; LowWarning/Below = onderkant (alleen temperatuur en vocht).
 */
enum SenseLimitStatus: string
{
    case Below = 'below';
    case LowWarning = 'low_warning';
    case Within = 'within';
    case Warning = 'warning';
    case Outside = 'outside';

    /**
     * Kleurtoon per meetwaarde: te koud blauw, te warm oranje/rood; vocht zoals het D1S-scherm
     * (te droog oranje, te vochtig blauw); CO₂ en VOC groen, geel, rood.
     */
    public function tone(SenseMetric $metric): string
    {
        if ($metric === SenseMetric::Humidity) {
            return match ($this) {
                self::Below => 'dry',
                self::LowWarning => 'dryish',
                self::Within => 'ok',
                self::Warning => 'cool',
                self::Outside => 'cold',
            };
        }

        return match ($this) {
            self::Below => 'cold',
            self::LowWarning => 'cool',
            self::Within => 'ok',
            self::Warning => 'warm',
            self::Outside => 'hot',
        };
    }

    public function pillVariant(SenseMetric $metric): string
    {
        return match ($this->tone($metric)) {
            'ok' => 'wp-pill--done',
            'warm', 'dryish', 'dry' => 'wp-pill--progress',
            'cool', 'cold' => 'wp-pill--cold',
            default => 'wp-pill--danger',
        };
    }

    public function labelKey(SenseMetric $metric): string
    {
        $group = match ($metric) {
            SenseMetric::Temperature => 'temperature',
            SenseMetric::Humidity => 'humidity',
            default => 'ceiling',
        };

        return 'sense.overview.level.'.$group.'.'.$this->value;
    }

    /** @return list<self> de standen die bij deze meetwaarde voorkomen, van laag naar hoog */
    public static function scaleFor(SenseMetric $metric): array
    {
        return $metric->isCeiling()
            ? [self::Within, self::Warning, self::Outside]
            : self::cases();
    }
}
