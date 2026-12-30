<?php

/*
 * Has this site been set up? Used by public/index.php and public/setup.php, before Laravel starts.
 * True once setup.php has finished, or once a database is named in .env or the server's environment.
 */
return (static function (): bool {
    $root = dirname(__DIR__);
    if (is_file($root.'/storage/app/installed') || getenv('DB_DATABASE') || getenv('DB_URL') || ! empty($_SERVER['DB_DATABASE'])) {
        return true;
    }
    $env = is_file($root.'/.env') ? (string) file_get_contents($root.'/.env') : '';

    return preg_match('/^\s*(?:export\s+)?(?:DB_DATABASE|DB_URL)\s*=[ \t]*(?!""|\'\'|#)\S/m', $env) === 1;
})();
