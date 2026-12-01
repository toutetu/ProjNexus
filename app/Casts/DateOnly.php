<?php

namespace App\Casts;

use DateTimeInterface;
use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * 日付だけを "Y-m-d" の形で保存する。
 *
 * Laravel 標準の date キャストは時刻付き（Y-m-d H:i:s）で保存する。SQLite では日付の列に
 * 時刻付きの文字列が入り、日付どうしの比較や日付ごとの集計がずれるため、このキャストを使う。
 *
 * @implements CastsAttributes<Carbon|null, mixed>
 */
class DateOnly implements CastsAttributes
{
    public function get(Model $model, string $key, mixed $value, array $attributes): ?Carbon
    {
        return $value === null ? null : Carbon::parse($value)->startOfDay();
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        if ($value === null) {
            return null;
        }

        $date = $value instanceof DateTimeInterface ? Carbon::instance($value) : Carbon::parse($value);

        return $date->toDateString();
    }
}
