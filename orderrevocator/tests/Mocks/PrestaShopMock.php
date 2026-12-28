<?php

/**
 * Minimal stand-ins for the PrestaShop core classes used by this module's
 * controllers, so they can be exercised by PHPUnit without a full shop install.
 * These are deliberately not full re-implementations - only the behaviour
 * this module actually relies on is reproduced.
 */

/**
 * Thrown by the Tools::redirect() stub instead of calling exit(), so tests
 * can catch it and inspect the URL the controller intended to redirect to.
 */
class RedirectException extends Exception
{
    public function __construct(private readonly string $url)
    {
        parent::__construct('Redirect to: ' . $url);
    }

    public function getUrl(): string
    {
        return $this->url;
    }
}

class Tools
{
    public const TEST_TOKEN = 'unit-test-token';

    public static function getValue(string $key, $default = false)
    {
        if (isset($_POST[$key])) {
            return $_POST[$key];
        }

        if (isset($_GET[$key])) {
            return $_GET[$key];
        }

        return $default;
    }

    public static function isSubmit(string $key): bool
    {
        return isset($_POST[$key]) || isset($_GET[$key]);
    }

    public static function getRemoteAddr(): string
    {
        return $_SERVER['REMOTE_ADDR'] ?? '';
    }

    public static function getToken(bool $page = true): string
    {
        return self::TEST_TOKEN;
    }

    public static function redirect(string $url): void
    {
        throw new RedirectException($url);
    }

    public static function redirectAdmin(string $url): void
    {
        throw new RedirectException($url);
    }

    public static function getAdminTokenLite(string $controller): string
    {
        return self::TEST_TOKEN;
    }
}

class Validate
{
    // Mirrors the real PrestaShop 9.x regex, verified against a live instance.
    public static function isName($name): bool
    {
        return is_string($name) && (bool) preg_match('/^[^0-9!<>,;?=+()@#"°{}_$%:¤|]*$/u', $name);
    }

    public static function isEmail($email): bool
    {
        return is_string($email) && filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
    }

    // Mirrors the real PrestaShop 9.x regex, verified against a live instance.
    public static function isReference($reference): bool
    {
        return is_string($reference) && (bool) preg_match('/^[^<>;={}]*$/u', $reference);
    }
}

class Configuration
{
    public static array $values = [];

    public static function get(string $key, $idLang = null, $idShopGroup = null, $idShop = null)
    {
        return self::$values[$key] ?? '';
    }

    public static function getGlobalValue(string $key)
    {
        return self::$values[$key] ?? false;
    }

    public static function updateGlobalValue(string $key, $value): bool
    {
        self::$values[$key] = (string) $value;

        return true;
    }
}

class Mail
{
    public const METHOD_DISABLE = 3;

    /** @var array<int, array<string, mixed>> */
    public static array $log = [];
    /** @var array<string, bool|Throwable> what Send() does, per template; true if not set */
    public static array $results = [];

    public static function Send(
        int $idLang,
        string $template,
        string $subject,
        array $templateVars,
        $to,
        $toName = null,
        $fromEmail = null,
        $fromName = null,
        $fileAttachment = null,
        $modeSmtp = null,
        $templatePath = null,
        $die = true,
        $idShop = null,
        $bcc = null,
        $replyTo = null,
        $replyToName = '',
    ): bool {
        self::$log[] = [
            'idLang' => $idLang,
            'template' => $template,
            'subject' => $subject,
            'templateVars' => $templateVars,
            'to' => $to,
            'toName' => $toName,
            'templatePath' => $templatePath,
            'idLang' => $idLang,
            'die' => $die,
            'idShop' => $idShop,
            'replyTo' => $replyTo,
            'replyToName' => $replyToName,
        ];

        $result = self::$results[$template] ?? true;
        if ($result instanceof Throwable) {
            throw $result;
        }

        return $result;
    }

    public static function reset(): void
    {
        self::$log = [];
        self::$results = [];
    }
}

class Cookie
{
    private array $data = [];

    public function __get($key)
    {
        return $this->data[$key] ?? null;
    }

    public function __set($key, $value): void
    {
        $this->data[$key] = $value;
    }

    public function __isset($key): bool
    {
        return isset($this->data[$key]);
    }

    public function __unset($key): void
    {
        unset($this->data[$key]);
    }

    public function write(): void
    {
        // no-op: values already live in $this->data for the duration of the test
    }
}

class Language
{
    private const LANGUAGES = [
        1 => ['id_lang' => 1, 'iso_code' => 'en', 'locale' => 'en-US'],
        2 => ['id_lang' => 2, 'iso_code' => 'de', 'locale' => 'de-DE'],
    ];

    public int $id;
    public string $iso_code;
    public string $locale;

    public function __construct(?int $id = null)
    {
        $this->id = $id ?? 1;
        $this->iso_code = self::LANGUAGES[$this->id]['iso_code'];
        $this->locale = self::LANGUAGES[$this->id]['locale'];
    }

    public static function getLanguages(bool $active = true): array
    {
        return array_values(self::LANGUAGES);
    }
}

class Link
{
    public function getModuleLink(string $module, string $controller, array $params = []): string
    {
        $url = "https://shop.test/module/{$module}/{$controller}";

        if (!empty($params)) {
            $url .= '?' . http_build_query($params);
        }

        return $url;
    }

    public function getPageLink(string $controller, $ssl = null): string
    {
        return "https://shop.test/{$controller}";
    }

    public function getAdminLink(string $controller, bool $withToken = true, array $sfParams = [], array $params = []): string
    {
        if ($withToken) {
            $params['_token'] = 'admin-token';
        }

        return "https://shop.test/admin/{$controller}?" . http_build_query($params);
    }
}

class TranslatorStub
{
    /** @var array<int, array{id: string, domain: ?string, locale: ?string}> */
    public static array $log = [];

    /** @param string|null $ownLocale set for a translator made for one language */
    public function __construct(private ?string $ownLocale = null)
    {
    }

    public function trans(string $id, array $params = [], ?string $domain = null, ?string $locale = null): string
    {
        $locale ??= $this->ownLocale;
        self::$log[] = ['id' => $id, 'domain' => $domain, 'locale' => $locale];

        return $locale === null ? $id : "[{$locale}] {$id}";
    }
}

class Shop
{
    public int $id = 1;
    /** @var int[] the shops of the current back office context */
    public static array $contextIds = [1];

    public static function getContextListShopID(): array
    {
        return self::$contextIds;
    }

    public static function addSqlRestriction($share = false, ?string $alias = null): string
    {
        return ' AND ' . ($alias === null ? '' : $alias . '.') . 'id_shop IN (' . implode(',', self::$contextIds) . ')';
    }
}

class PrestaShopLogger
{
    /** @var array<int, array{message: string, severity: int, objectId: ?int}> */
    public static array $log = [];

    public static function addLog($message, $severity = 1, $errorCode = null, $objectType = null, $objectId = null, $allowDuplicate = false): bool
    {
        self::$log[] = ['message' => $message, 'severity' => $severity, 'objectId' => $objectId];

        return true;
    }
}

class Media
{
    public static int $cacheCleared = 0;

    public static function clearCache(): void
    {
        ++self::$cacheCleared;
    }
}

class SmartyStub
{
    public array $assigned = [];

    public function assign(array $vars): void
    {
        $this->assigned = array_merge($this->assigned, $vars);
    }
}

class Meta
{
    /** @var array<string, array{title: string}> the entries under "SEO & URLs" */
    public static array $pages = [];

    public static function getMetaByPage($page, $idLang)
    {
        return self::$pages[$page] ?? false;
    }
}

class ControllerStub
{
    /** @var array<int, array{id: string, path: string, params: array}> */
    public array $registeredStylesheets = [];

    public function registerStylesheet(string $id, string $path, array $params = []): void
    {
        $this->registeredStylesheets[] = ['id' => $id, 'path' => $path, 'params' => $params];
    }
}

class Context
{
    public Cookie $cookie;
    public Language $language;
    public Link $link;
    public SmartyStub $smarty;
    public ControllerStub $controller;
    public Shop $shop;

    public function getTranslator(): TranslatorStub
    {
        return new TranslatorStub();
    }

    public function getTranslatorFromLocale(string $locale): TranslatorStub
    {
        return new TranslatorStub($locale);
    }

    public function __construct()
    {
        $this->shop = new Shop();
        $this->cookie = new Cookie();
        $this->language = new Language();
        $this->link = new Link();
        $this->smarty = new SmartyStub();
        $this->controller = new ControllerStub();
    }
}

class Module
{
    public Context $context;
    public array $errors = [];

    // Properties a real module sets on itself in its constructor - declared
    // here so PHP 8.2+'s deprecation of dynamic properties doesn't trip tests.
    public string $name = '';
    public string $tab = '';
    public string $version = '';
    public string $author = '';
    public int $need_instance = 0;
    public array $ps_versions_compliancy = [];
    public bool $bootstrap = false;
    public string $displayName = '';
    public string $description = '';

    public array $tabs = [];

    /** @var array<int, string> hooks registered via registerHook(), for assertions */
    public array $registeredHooks = [];
    /** @var array<int, string> hooks removed via unregisterHook(), for assertions */
    public array $unregisteredHooks = [];
    public ?string $lastFetchedTemplate = null;
    /** @var array<int, array{id: string, domain: ?string}> recorded trans() calls, for asserting translation domains */
    public array $translationLog = [];

    public function __construct()
    {
        $this->context = new Context();
    }

    public function trans(string $id, array $params = [], ?string $domain = null): string
    {
        $this->translationLog[] = ['id' => $id, 'domain' => $domain];

        return $id;
    }

    public function install(): bool
    {
        return true;
    }

    public function uninstall(): bool
    {
        return true;
    }

    public function registerHook(string $hookName): bool
    {
        $this->registeredHooks[] = $hookName;

        return true;
    }

    public function unregisterHook(string $hookName): bool
    {
        $this->unregisteredHooks[] = $hookName;

        return true;
    }

    public function displayConfirmation(string $message): string
    {
        return '<confirmation>' . $message . '</confirmation>';
    }

    public function displayError(string $message): string
    {
        return '<error>' . $message . '</error>';
    }

    public function fetch(string $template): string
    {
        $this->lastFetchedTemplate = $template;

        return '<!-- rendered: ' . $template . ' -->';
    }
}

class ModuleFrontController extends Module
{
    // public in PrestaShop's controllers: a module controller must not declare them again with less visibility
    // ($errors comes from the Module stand-in this class extends)
    public $warning = [];
    public $success = [];
    public $info = [];

    public ?string $lastTemplate = null;

    public function initContent(): void
    {
        // no-op stand-in for the real parent controller's heavy lifting
    }

    public function getPageName()
    {
        return 'module-orderrevocator-form';
    }

    /** As in PrestaShop: without an own SEO entry the meta title is the shop name. */
    public function getTemplateVarPage()
    {
        return ['title' => '', 'meta' => ['title' => Meta::$pages[$this->getPageName()]['title'] ?? 'Example Shop']];
    }

    public function getBreadcrumb()
    {
        return $this->getBreadcrumbLinks();
    }

    protected function getBreadcrumbLinks()
    {
        return ['links' => [['title' => 'Home', 'url' => '/']]];
    }

    public function setTemplate(string $template): void
    {
        $this->lastTemplate = $template;
    }
}
