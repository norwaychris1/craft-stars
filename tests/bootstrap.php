<?php
// Finds Composer's autoloader: STARS_AUTOLOAD, then this plugin's own vendor, then a Craft project above it.
// With STARS_CRAFT_BASE set (a Craft project folder with the plugin installed), boot that whole Craft app
// so the tests in tests/integration can run. Without it only the unit tests can run.
$craftBase = getenv('STARS_CRAFT_BASE');
if ($craftBase && is_file($craftBase . '/bootstrap.php')) {
    require $craftBase . '/bootstrap.php';
    require CRAFT_VENDOR_PATH . '/craftcms/cms/bootstrap/console.php';
    spl_autoload_register(function ($class) {
        $prefix = 'urgesta\\stars\\tests\\';
        if (strpos($class, $prefix) === 0) {
            $path = __DIR__ . '/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
            if (is_file($path)) {
                require $path;
            }
        }
    });
    return;
}

$candidates = array_filter([
    getenv('STARS_AUTOLOAD') ?: null,
    __DIR__ . '/../vendor/autoload.php',
    __DIR__ . '/../../../vendor/autoload.php',
]);
foreach ($candidates as $file) {
    if (is_file($file)) {
        require $file;
        require_once dirname($file) . '/yiisoft/yii2/Yii.php';
        // The global Craft class (Craft::t and friends) is not autoloaded by Composer.
        if (!class_exists('Craft', false) && is_file(dirname($file) . '/craftcms/cms/src/Craft.php')) {
            require_once dirname($file) . '/craftcms/cms/src/Craft.php';
        }
        spl_autoload_register(function ($class) {
            $prefix = 'urgesta\\stars\\';
            if (strpos($class, $prefix) === 0) {
                $path = __DIR__ . '/../src/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
                if (is_file($path)) {
                    require $path;
                }
            }
        });
        return;
    }
}
fwrite(STDERR, "No Composer autoloader found. Set STARS_AUTOLOAD to a vendor/autoload.php that has yiisoft/yii2.\n");
exit(1);
