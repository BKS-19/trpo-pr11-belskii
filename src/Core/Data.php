<?php

declare(strict_types=1);

namespace App\Core;

use RuntimeException;

final class Data
{
    public static function json(string $path): array
    {
        $contents = is_readable($path) ? file_get_contents($path) : false;

        if ($contents === false) {
            throw new RuntimeException('Не удалось прочитать данные.');
        }

        return json_decode($contents, true, 512, JSON_THROW_ON_ERROR);
    }

    public static function csv(string $path): array
    {
        $file = is_readable($path) ? fopen($path, 'rb') : false;

        if ($file === false) {
            throw new RuntimeException('Не удалось прочитать таблицу.');
        }

        try {
            $columns = fgetcsv($file, 0, ';', '"', '');

            if ($columns === false || $columns === [null]) {
                throw new RuntimeException('В таблице нет заголовков.');
            }
            $rows = [];

            $columns[0] = preg_replace('/^\xEF\xBB\xBF/', '', $columns[0]);

            while (($row = fgetcsv($file, 0, ';', '"', '')) !== false) {
                if ($row !== [null]) {
                    $rows[] = array_combine($columns, $row);
                }
            }

            return $rows;
        } finally {
            fclose($file);
        }
    }
}
