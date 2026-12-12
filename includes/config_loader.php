<?php
/**
 * Leitura da configuração privada (includes/config.php).
 *   fp_config('smtp.host')  ·  fp_config('update.branch', 'main')
 */
if (!function_exists('fp_config')) {
    function fp_config(string $key, $default = null) {
        static $cfg = null;
        if ($cfg === null) {
            $file = __DIR__ . '/config.php';
            $cfg = is_file($file) ? (require $file) : [];
            if (!is_array($cfg)) $cfg = [];
        }
        $node = $cfg;
        foreach (explode('.', $key) as $part) {
            if (!is_array($node) || !array_key_exists($part, $node)) return $default;
            $node = $node[$part];
        }
        return $node;
    }
}
