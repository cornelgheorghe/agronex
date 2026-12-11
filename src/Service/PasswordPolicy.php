<?php

namespace App\Service;

/** The password rules, shown to people in Romanian. */
final class PasswordPolicy
{
    public const MIN_LENGTH = 8;
    private const MAX_LENGTH = 4096;

    /** @return list<string> problems; empty when the password is accepted */
    public static function check(string $password, string $confirmation, string $email = ''): array
    {
        $errors = [];
        $length = mb_strlen($password);
        if ($length < self::MIN_LENGTH) {
            $errors[] = sprintf('Parola trebuie să aibă cel puțin %d caractere.', self::MIN_LENGTH);
        } elseif ($length > self::MAX_LENGTH) {
            $errors[] = 'Parola este prea lungă.';
        } elseif ($email !== '' && mb_strtolower($password) === mb_strtolower($email)) {
            $errors[] = 'Parola nu poate fi chiar adresa de email.';
        } elseif (count(array_unique(mb_str_split($password))) < 4) {
            $errors[] = 'Parola este prea simplă. Folosește mai multe caractere diferite.';
        }
        if ($password !== $confirmation) {
            $errors[] = 'Cele două parole nu coincid.';
        }

        return $errors;
    }
}
