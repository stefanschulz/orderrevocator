<?php

/**
 * Stand-ins for the back office classes of PrestaShop, reduced to what this
 * module relies on.
 */

class Tab
{
    /** @var array<string, int> class name => ID of the menu entries that exist */
    public static array $existing = [];
    /** @var Tab[] */
    public static array $added = [];

    public string $class_name = '';
    public string $module = '';
    public int $id_parent = 0;
    public bool $active = false;
    public bool $enabled = false;
    public string $wording = '';
    public string $wording_domain = '';
    public array $name = [];

    public static function reset(): void
    {
        self::$existing = ['AdminParentOrders' => 3];
        self::$added = [];
    }

    public static function getIdFromClassName(string $className)
    {
        return self::$existing[$className] ?? false;
    }

    public function add(): bool
    {
        self::$existing[$this->class_name] = 100;
        self::$added[] = $this;

        return true;
    }
}

class HelperForm
{
    /** @var array{forms: array, values: array}|null what was rendered last */
    public static ?array $rendered = null;

    public $module;
    public string $submit_action = '';
    public string $currentIndex = '';
    public string $token = '';
    public int $default_form_language = 0;
    public array $fields_value = [];

    public function generateForm(array $forms): string
    {
        self::$rendered = ['forms' => $forms, 'values' => $this->fields_value];

        return '<form></form>';
    }
}

class ModuleAdminController
{
    /** @var array<string, bool> permissions of the logged-in employee on the menu entry */
    public static array $permissions = [];

    public Context $context;
    public bool $bootstrap = false;
    public string $table = '';
    public string $identifier = '';
    public bool $list_no_link = false;
    public string $_defaultOrderBy = '';
    public string $_defaultOrderWay = '';
    public string $_where = '';
    public array $fields_list = [];
    public array $actions = [];
    public array $toolbar_btn = ['new' => []];
    public array $errors = [];
    public array $confirmations = [];

    public function __construct()
    {
        $this->context = new Context();
    }

    public function access(string $action): bool
    {
        return self::$permissions[$action] ?? true;
    }

    public function addRowAction(string $action): void
    {
        $this->actions[] = $action;
    }

    public function initToolbar(): void
    {
    }

    public function initContent(): void
    {
    }

    public function renderList()
    {
        return '<list></list>';
    }

    public function postProcess()
    {
        return false;
    }

    public function trans(string $id, array $params = [], ?string $domain = null): string
    {
        return $id;
    }
}
