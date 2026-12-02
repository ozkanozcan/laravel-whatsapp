<?php

namespace OzkanOzcan\LaravelWhatsapp\Webhook;

/**
 * Lenient readers for decoded notification arrays. A missing or oddly typed
 * field becomes an empty value, so new or unusual Meta payloads never throw.
 *
 * @internal
 */
final class Cast
{
    /**
     * @param  array<mixed>  $data
     */
    public static function string(array $data, string $key): string
    {
        $value = $data[$key] ?? '';

        return is_string($value) || is_int($value) || is_float($value) ? (string) $value : '';
    }

    /**
     * @param  array<mixed>  $data
     */
    public static function bool(array $data, string $key): bool
    {
        return ($data[$key] ?? false) === true;
    }

    /**
     * @param  array<mixed>  $data
     */
    public static function int(array $data, string $key): int
    {
        $value = $data[$key] ?? 0;

        return is_numeric($value) ? (int) $value : 0;
    }

    /**
     * @param  array<mixed>  $data
     */
    public static function float(array $data, string $key): float
    {
        $value = $data[$key] ?? 0;

        return is_numeric($value) ? (float) $value : 0.0;
    }

    /**
     * The object under $key, or null when it is absent or not an object.
     *
     * @param  array<mixed>  $data
     * @return array<string, mixed>|null
     */
    public static function object(array $data, string $key): ?array
    {
        $value = $data[$key] ?? null;

        return is_array($value) ? $value : null;
    }

    /**
     * The objects of the list under $key; anything else in it is skipped.
     *
     * @param  array<mixed>  $data
     * @return list<array<string, mixed>>
     */
    public static function objects(array $data, string $key): array
    {
        $value = $data[$key] ?? null;

        return is_array($value) ? array_values(array_filter($value, 'is_array')) : [];
    }

    /**
     * Unix seconds (as Meta sends them, a string) as a UTC time, or null.
     */
    public static function time(string $timestamp): ?\DateTimeImmutable
    {
        if ($timestamp === '' || ! ctype_digit($timestamp)) {
            return null;
        }

        return (new \DateTimeImmutable('@' . $timestamp))->setTimezone(new \DateTimeZone('UTC'));
    }
}
