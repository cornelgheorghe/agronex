<?php

/*
 * Hostico disables escapeshellarg(). The console calls it (unqualified, from this namespace) only to write the
 * command line into the log when a command fails, and the missing function then hides the real error behind
 * "Attempted to call undefined function escapeshellarg". This stand-in quotes the same way; it is used only
 * when the real function is missing, and only for that log line.
 */

namespace Symfony\Component\Console\Input;

if (!\function_exists('escapeshellarg') && !\function_exists(__NAMESPACE__.'\escapeshellarg')) {
    function escapeshellarg(string $arg): string
    {
        return "'".str_replace("'", "'\\''", $arg)."'";
    }
}
