<?php

namespace App\Repository;

/**
 * SQL for "every word appears in one of these columns". The tables use
 * utf8mb4_unicode_ci, so "subventii" also finds "subvenții".
 */
final class Like
{
    /**
     * @param list<string> $columns
     * @param list<string> $words
     *
     * @return array{0: string, 1: list<string>} the WHERE condition and its parameters
     */
    public static function allWords(array $columns, array $words): array
    {
        $parts = [];
        $params = [];
        foreach ($words as $word) {
            $pattern = '%'.addcslashes($word, '%_\\').'%';
            $parts[] = '('.implode(' OR ', array_map(static fn (string $c) => "$c LIKE ?", $columns)).')';
            array_push($params, ...array_fill(0, \count($columns), $pattern));
        }

        return [$parts === [] ? '1 = 0' : implode(' AND ', $parts), $params];
    }
}
