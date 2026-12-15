<?php

namespace App\Core\Enums;

enum FoodType: string
{
    case Veg = 'veg';
    case NonVeg = 'non_veg';
    case Egg = 'egg';

    public function label(): string
    {
        return match ($this) {
            self::Veg => 'Veg',
            self::NonVeg => 'Non Veg',
            self::Egg => 'Egg',
        };
    }

    /** Accepts the many spellings found in menu spreadsheets. */
    public static function parse(?string $value): self
    {
        $v = strtolower(preg_replace('/[^a-z]/i', '', (string) $value));

        return match (true) {
            in_array($v, ['nonveg', 'nv', 'nonvegetarian', 'meat', 'chicken', 'mutton', 'fish'], true) => self::NonVeg,
            in_array($v, ['egg', 'eggetarian', 'containsegg'], true) => self::Egg,
            default => self::Veg,
        };
    }

    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn ($c) => [$c->value => $c->label()])->all();
    }
}
