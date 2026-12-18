<?php
declare(strict_types=1);

final class Json
{
    public static function fromFile(string $file, array $fallback = []): array
    {
        $json = @file_get_contents($file);
        if ($json === false || $json === '') {
            return $fallback;
        }

        $data = json_decode($json, true);
        return is_array($data) ? $data : $fallback;
    }
}