<?php

use App\Kernel;

date_default_timezone_set('Africa/Libreville');

// Dev / extractions Oracle : éviter OOM 128M (réponse coupée → faux positif CORS).
if (\function_exists('ini_set')) {
    @ini_set('memory_limit', '512M');
}

require_once dirname(__DIR__).'/vendor/autoload_runtime.php';

return static function (array $context) {
    return new Kernel($context['APP_ENV'], (bool) $context['APP_DEBUG']);
};
