<?php
/**
 * league/commonmark 2.13.3 独立自动加载器（零 Composer 依赖）
 * 包含：league/commonmark, league/config, nette/schema, nette/utils,
 *       psr/event-dispatcher, symfony/deprecation-contracts, symfony/polyfill-php80
 * 要求：PHP >= 7.4 且启用 mbstring 扩展
 */
if (defined('FP_COMMONMARK_AUTOLOADED')) { return; }
define('FP_COMMONMARK_AUTOLOADED', true);

spl_autoload_register(static function ($class) {
    $base = __DIR__ . '/';
    static $prefixes = array(
        'League\\CommonMark\\'    => 'league/commonmark/src/',
        'League\\Config\\'        => 'league/config/src/',
        'Dflydev\\DotAccessData\\' => 'dflydev/dot-access-data/src/',
        'Psr\\EventDispatcher\\' => 'psr/event-dispatcher/src/',
        'Symfony\\Polyfill\\Php80\\' => 'symfony/polyfill-php80/',
    );
    foreach ($prefixes as $prefix => $dir) {
        $len = strlen($prefix);
        if (strncmp($prefix, $class, $len) === 0) {
            $file = $base . $dir . str_replace('\\', '/', substr($class, $len)) . '.php';
            if (is_file($file)) { require_once $file; return; }
        }
    }
    static $classmap = array(
        'Attribute' => 'symfony/polyfill-php80/Resources/stubs/Attribute.php',
        'Nette\\ArgumentOutOfRangeException' => 'nette/utils/src/exceptions.php',
        'Nette\\DeprecatedException' => 'nette/utils/src/exceptions.php',
        'Nette\\DirectoryNotFoundException' => 'nette/utils/src/exceptions.php',
        'Nette\\FileNotFoundException' => 'nette/utils/src/exceptions.php',
        'Nette\\HtmlStringable' => 'nette/utils/src/HtmlStringable.php',
        'Nette\\IOException' => 'nette/utils/src/exceptions.php',
        'Nette\\InvalidArgumentException' => 'nette/utils/src/exceptions.php',
        'Nette\\InvalidStateException' => 'nette/utils/src/exceptions.php',
        'Nette\\Iterators\\CachingIterator' => 'nette/utils/src/Iterators/CachingIterator.php',
        'Nette\\Iterators\\Mapper' => 'nette/utils/src/Iterators/Mapper.php',
        'Nette\\Localization\\Translator' => 'nette/utils/src/Translator.php',
        'Nette\\MemberAccessException' => 'nette/utils/src/exceptions.php',
        'Nette\\NotImplementedException' => 'nette/utils/src/exceptions.php',
        'Nette\\NotSupportedException' => 'nette/utils/src/exceptions.php',
        'Nette\\OutOfRangeException' => 'nette/utils/src/exceptions.php',
        'Nette\\Schema\\Context' => 'nette/schema/src/Schema/Context.php',
        'Nette\\Schema\\DynamicParameter' => 'nette/schema/src/Schema/DynamicParameter.php',
        'Nette\\Schema\\Elements\\AnyOf' => 'nette/schema/src/Schema/Elements/AnyOf.php',
        'Nette\\Schema\\Elements\\Base' => 'nette/schema/src/Schema/Elements/Base.php',
        'Nette\\Schema\\Elements\\Structure' => 'nette/schema/src/Schema/Elements/Structure.php',
        'Nette\\Schema\\Elements\\Type' => 'nette/schema/src/Schema/Elements/Type.php',
        'Nette\\Schema\\Expect' => 'nette/schema/src/Schema/Expect.php',
        'Nette\\Schema\\Helpers' => 'nette/schema/src/Schema/Helpers.php',
        'Nette\\Schema\\Message' => 'nette/schema/src/Schema/Message.php',
        'Nette\\Schema\\Processor' => 'nette/schema/src/Schema/Processor.php',
        'Nette\\Schema\\Schema' => 'nette/schema/src/Schema/Schema.php',
        'Nette\\Schema\\ValidationException' => 'nette/schema/src/Schema/ValidationException.php',
        'Nette\\SmartObject' => 'nette/utils/src/SmartObject.php',
        'Nette\\StaticClass' => 'nette/utils/src/StaticClass.php',
        'Nette\\UnexpectedValueException' => 'nette/utils/src/exceptions.php',
        'Nette\\Utils\\ArrayHash' => 'nette/utils/src/Utils/ArrayHash.php',
        'Nette\\Utils\\ArrayList' => 'nette/utils/src/Utils/ArrayList.php',
        'Nette\\Utils\\Arrays' => 'nette/utils/src/Utils/Arrays.php',
        'Nette\\Utils\\AssertionException' => 'nette/utils/src/Utils/exceptions.php',
        'Nette\\Utils\\Callback' => 'nette/utils/src/Utils/Callback.php',
        'Nette\\Utils\\DateTime' => 'nette/utils/src/Utils/DateTime.php',
        'Nette\\Utils\\FileSystem' => 'nette/utils/src/Utils/FileSystem.php',
        'Nette\\Utils\\Floats' => 'nette/utils/src/Utils/Floats.php',
        'Nette\\Utils\\Helpers' => 'nette/utils/src/Utils/Helpers.php',
        'Nette\\Utils\\Html' => 'nette/utils/src/Utils/Html.php',
        'Nette\\Utils\\IHtmlString' => 'nette/utils/src/compatibility.php',
        'Nette\\Utils\\ITranslator' => 'nette/utils/src/compatibility.php',
        'Nette\\Utils\\Image' => 'nette/utils/src/Utils/Image.php',
        'Nette\\Utils\\ImageException' => 'nette/utils/src/Utils/exceptions.php',
        'Nette\\Utils\\Json' => 'nette/utils/src/Utils/Json.php',
        'Nette\\Utils\\JsonException' => 'nette/utils/src/Utils/exceptions.php',
        'Nette\\Utils\\ObjectHelpers' => 'nette/utils/src/Utils/ObjectHelpers.php',
        'Nette\\Utils\\ObjectMixin' => 'nette/utils/src/Utils/ObjectMixin.php',
        'Nette\\Utils\\Paginator' => 'nette/utils/src/Utils/Paginator.php',
        'Nette\\Utils\\Random' => 'nette/utils/src/Utils/Random.php',
        'Nette\\Utils\\Reflection' => 'nette/utils/src/Utils/Reflection.php',
        'Nette\\Utils\\RegexpException' => 'nette/utils/src/Utils/exceptions.php',
        'Nette\\Utils\\Strings' => 'nette/utils/src/Utils/Strings.php',
        'Nette\\Utils\\Type' => 'nette/utils/src/Utils/Type.php',
        'Nette\\Utils\\UnknownImageFileException' => 'nette/utils/src/Utils/exceptions.php',
        'Nette\\Utils\\Validators' => 'nette/utils/src/Utils/Validators.php',
        'PhpToken' => 'symfony/polyfill-php80/Resources/stubs/PhpToken.php',
        'Stringable' => 'symfony/polyfill-php80/Resources/stubs/Stringable.php',
        'UnhandledMatchError' => 'symfony/polyfill-php80/Resources/stubs/UnhandledMatchError.php',
        'ValueError' => 'symfony/polyfill-php80/Resources/stubs/ValueError.php',
    );
    if (isset($classmap[$class])) {
        $file = $base . $classmap[$class];
        if (is_file($file)) { require_once $file; }
    }
});

if (!function_exists('trigger_deprecation')) {
    require_once __DIR__ . '/symfony/deprecation-contracts/function.php';
}
require_once __DIR__ . '/symfony/polyfill-php80/bootstrap.php';
