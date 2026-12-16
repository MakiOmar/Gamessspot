<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Title
    |--------------------------------------------------------------------------
    |
    | Here you can change the default title of your admin panel.
    |
    | For detailed instructions you can look the title section here:
    | https://github.com/jeroennoten/Laravel-AdminLTE/wiki/Basic-Configuration
    |
    */

    'title' => 'Games Spot',
    'title_prefix' => '',
    'title_postfix' => '',

    /*
    |--------------------------------------------------------------------------
    | Favicon
    |--------------------------------------------------------------------------
    |
    | Here you can activate the favicon.
    |
    | For detailed instructions you can look the favicon section here:
    | https://github.com/jeroennoten/Laravel-AdminLTE/wiki/Basic-Configuration
    |
    */

    'use_ico_only' => false,
    'use_full_favicon' => false,

    /*
    |--------------------------------------------------------------------------
    | Google Fonts
    |--------------------------------------------------------------------------
    |
    | Here you can allow or not the use of external google fonts. Disabling the
    | google fonts may be useful if your admin panel internet access is
    | restricted somehow.
    |
    | For detailed instructions you can look the google fonts section here:
    | https://github.com/jeroennoten/Laravel-AdminLTE/wiki/Basic-Configuration
    |
    */

    'google_fonts' => [
        'allowed' => true,
    ],

    /*
    |--------------------------------------------------------------------------
    | Admin Panel Logo
    |--------------------------------------------------------------------------
    |
    | Here you can change the logo of your admin panel.
    |
    | For detailed instructions you can look the logo section here:
    | https://github.com/jeroennoten/Laravel-AdminLTE/wiki/Basic-Configuration
    |
    */

    'logo' => '<b>Games</b>Spot',
    'logo_img' => 'assets/img/finallogo.png',
    'logo_img_class' => 'brand-image img-circle elevation-3',
    'logo_img_xl' => null,
    'logo_img_xl_class' => 'brand-image-xs',
    'logo_img_alt' => 'Game spot',

    /*
    |--------------------------------------------------------------------------
    | Authentication Logo
    |--------------------------------------------------------------------------
    |
    | Here you can setup an alternative logo to use on your login and register
    | screens. When disabled, the admin panel logo will be used instead.
    |
    | For detailed instructions you can look the auth logo section here:
    | https://github.com/jeroennoten/Laravel-AdminLTE/wiki/Basic-Configuration
    |
    */

    'auth_logo' => [
        'enabled' => false,
        'img' => [
            'path' => 'assets/img/finallogo.png',
            'alt' => 'Game spot',
            'class' => '',
            'width' => 50,
            'height' => 50,
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Preloader Animation
    |--------------------------------------------------------------------------
    |
    | Here you can change the preloader animation configuration. Currently, two
    | modes are supported: 'fullscreen' for a fullscreen preloader animation
    | and 'cwrapper' to attach the preloader animation into the content-wrapper
    | element and avoid overlapping it with the sidebars and the top navbar.
    |
    | For detailed instructions you can look the preloader section here:
    | https://github.com/jeroennoten/Laravel-AdminLTE/wiki/Basic-Configuration
    |
    */

    'preloader' => [
        'enabled' => true,
        'mode' => 'fullscreen',
        'img' => [
            'path' => 'assets/img/finallogo.png',
            'alt' => 'GamesSpot Preloader Image',
            'effect' => 'animation__shake',
            'width' => 150,
            'height' => 150,
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | User Menu
    |--------------------------------------------------------------------------
    |
    | Here you can activate and change the user menu.
    |
    | For detailed instructions you can look the user menu section here:
    | https://github.com/jeroennoten/Laravel-AdminLTE/wiki/Basic-Configuration
    |
    */

    'usermenu_enabled' => true,
    'usermenu_header' => false,
    'usermenu_header_class' => 'bg-primary',
    'usermenu_image' => false,
    'usermenu_desc' => false,
    'usermenu_profile_url' => false,

    /*
    |--------------------------------------------------------------------------
    | Layout
    |--------------------------------------------------------------------------
    |
    | Here we change the layout of your admin panel.
    |
    | For detailed instructions you can look the layout section here:
    | https://github.com/jeroennoten/Laravel-AdminLTE/wiki/Layout-and-Styling-Configuration
    |
    */

    'layout_topnav' => null,
    'layout_boxed' => null,
    'layout_fixed_sidebar' => true,
    'layout_fixed_navbar' => null,
    'layout_fixed_footer' => null,
    'layout_dark_mode' => null,

    /*
    |--------------------------------------------------------------------------
    | Authentication Views Classes
    |--------------------------------------------------------------------------
    |
    | Here you can change the look and behavior of the authentication views.
    |
    | For detailed instructions you can look the auth classes section here:
    | https://github.com/jeroennoten/Laravel-AdminLTE/wiki/Layout-and-Styling-Configuration
    |
    */

    'classes_auth_card' => 'card-outline card-warning',
    'classes_auth_header' => '',
    'classes_auth_body' => '',
    'classes_auth_footer' => '',
    'classes_auth_icon' => '',
    'classes_auth_btn' => 'btn-flat btn-warning',

    /*
    |--------------------------------------------------------------------------
    | Admin Panel Classes
    |--------------------------------------------------------------------------
    |
    | Here you can change the look and behavior of the admin panel.
    |
    | For detailed instructions you can look the admin panel classes here:
    | https://github.com/jeroennoten/Laravel-AdminLTE/wiki/Layout-and-Styling-Configuration
    |
    */

    'classes_body' => '',
    'classes_brand' => '',
    'classes_brand_text' => '',
    'classes_content_wrapper' => '',
    'classes_content_header' => '',
    'classes_content' => '',
    'classes_sidebar' => 'sidebar-dark-primary elevation-4',
    'classes_sidebar_nav' => '',
    'classes_topnav' => 'navbar-white navbar-light',
    'classes_topnav_nav' => 'navbar-expand',
    'classes_topnav_container' => 'container',

    /*
    |--------------------------------------------------------------------------
    | Sidebar
    |--------------------------------------------------------------------------
    |
    | Here we can modify the sidebar of the admin panel.
    |
    | For detailed instructions you can look the sidebar section here:
    | https://github.com/jeroennoten/Laravel-AdminLTE/wiki/Layout-and-Styling-Configuration
    |
    */

    'sidebar_mini' => 'lg',
    'sidebar_collapse' => false,
    'sidebar_collapse_auto_size' => false,
    'sidebar_collapse_remember' => false,
    'sidebar_collapse_remember_no_transition' => true,
    'sidebar_scrollbar_theme' => 'os-theme-light',
    'sidebar_scrollbar_auto_hide' => 'l',
    'sidebar_nav_accordion' => true,
    'sidebar_nav_animation_speed' => 300,

    /*
    |--------------------------------------------------------------------------
    | Control Sidebar (Right Sidebar)
    |--------------------------------------------------------------------------
    |
    | Here we can modify the right sidebar aka control sidebar of the admin panel.
    |
    | For detailed instructions you can look the right sidebar section here:
    | https://github.com/jeroennoten/Laravel-AdminLTE/wiki/Layout-and-Styling-Configuration
    |
    */

    'right_sidebar' => false,
    'right_sidebar_icon' => 'fas fa-cogs',
    'right_sidebar_theme' => 'dark',
    'right_sidebar_slide' => true,
    'right_sidebar_push' => true,
    'right_sidebar_scrollbar_theme' => 'os-theme-light',
    'right_sidebar_scrollbar_auto_hide' => 'l',

    /*
    |--------------------------------------------------------------------------
    | URLs
    |--------------------------------------------------------------------------
    |
    | Here we can modify the url settings of the admin panel.
    |
    | For detailed instructions you can look the urls section here:
    | https://github.com/jeroennoten/Laravel-AdminLTE/wiki/Basic-Configuration
    |
    */

    'use_route_url' => false,
    'dashboard_url' => 'manager',
    'logout_url' => 'manager/logout',
    'login_url' => 'manager/login',
    'register_url' => 'manager/register',
    'password_reset_url' => 'password/reset',
    'password_email_url' => 'password/email',
    'profile_url' => false,
    'disable_darkmode_routes' => false,

    /*
    |--------------------------------------------------------------------------
    | Laravel Asset Bundling
    |--------------------------------------------------------------------------
    |
    | Here we can enable the Laravel Asset Bundling option for the admin panel.
    | Currently, the next modes are supported: 'mix', 'vite' and 'vite_js_only'.
    | When using 'vite_js_only', it's expected that your CSS is imported using
    | JavaScript. Typically, in your application's 'resources/js/app.js' file.
    | If you are not using any of these, leave it as 'false'.
    |
    | For detailed instructions you can look the asset bundling section here:
    | https://github.com/jeroennoten/Laravel-AdminLTE/wiki/Other-Configuration
    |
    */

    'laravel_asset_bundling' => false,
    'laravel_css_path' => 'css/app.css',
    'laravel_js_path' => 'js/app.js',

    /*
    |--------------------------------------------------------------------------
    | Menu Items
    |--------------------------------------------------------------------------
    |
    | Here we can modify the sidebar/top navigation of the admin panel.
    |
    | For detailed instructions you can look here:
    | https://github.com/jeroennoten/Laravel-AdminLTE/wiki/Menu-Configuration
    |
    */

    'menu' => [
        [
            'type' => 'navbar-search',
            'text' => 'Enter email, phone, or name',
            'topnav_right' => true,
            'route' => 'manager.orders.qsearch',
            'method' => 'get',
            'input_name' => 'search',
            'id' => 'search-query',
            'can' => 'search-customer-orders',
        ],
        [
            'type' => 'fullscreen-widget',
            'topnav_right' => true,
        ],
        // Dashboard
        [
            'text' => 'Dashboard',
            'route' => 'manager.dashboard',
            'icon' => 'bi bi-palette',
            'can' => 'access-dashboard',
        ],

        // Games
        [
            'text' => 'Games',
            'icon' => 'bi bi-speedometer',
            'can' => 'manage-games',
            'submenu' => [
                [
                    'text' => 'Edit/Add Games',
                    'route' => 'manager.games',
                    'icon' => 'bi bi-circle',
                    'can' => 'edit-games',
                ],
                [
                    'text' => 'PS4 Games',
                    'route' => 'manager.games.ps4',
                    'icon' => 'bi bi-circle',
                ],
                [
                    'text' => 'WooCommerce eligible PS4',
                    'route' => 'manager.games.ps4.woocommerce',
                    'icon' => 'bi bi-circle',
                    'can' => 'manage-options',
                ],
                [
                    'text' => 'PS5 Games',
                    'route' => 'manager.games.ps5',
                    'icon' => 'bi bi-circle',
                ],
                [
                    'text' => 'Xbox Games',
                    'route' => 'manager.games.xbox',
                    'icon' => 'bi bi-circle',
                    'can' => 'xbox-enabled',
                ],
            ],
        ],

        // Subscriptions (PS Plus, etc. — same sell flow as games)
        [
            'text' => 'Subscriptions',
            'icon' => 'bi bi-calendar-check',
            'can' => 'manage-games',
            'submenu' => [
                [
                    'text' => 'Edit/Add Subscriptions',
                    'route' => 'manager.subscriptions',
                    'icon' => 'bi bi-circle',
                    'can' => 'edit-games',
                ],
                [
                    'text' => 'PS4 Subscriptions',
                    'route' => 'manager.subscriptions.ps4',
                    'icon' => 'bi bi-circle',
                ],
                [
                    'text' => 'PS5 Subscriptions',
                    'route' => 'manager.subscriptions.ps5',
                    'icon' => 'bi bi-circle',
                ],
                [
                    'text' => 'Xbox Subscriptions',
                    'route' => 'manager.subscriptions.xbox',
                    'icon' => 'bi bi-circle',
                    'can' => 'xbox-enabled',
                ],
            ],
        ],

        // Gift Cards
        [
            'text' => 'Gift Cards',
            'icon' => 'bi bi-box-seam-fill',
            'can' => 'manage-gift-cards',
            'submenu' => [
                [
                    'text' => 'Categories',
                    'route' => 'card-categories.index',
                    'icon' => 'bi bi-circle',
                    'can' => 'manage-options',
                ],
                [
                    'text' => 'Gift Cards List/Add',
                    'route' => 'cards.index',
                    'icon' => 'bi bi-circle',
                    'can' => 'manage-options',
                ],
                [
                    'text' => 'Sell Gift Cards',
                    'route' => 'manager.sell-cards',
                    'icon' => 'bi bi-circle',
                ],
                [
                    'text' => 'Gift Cards Sell Log',
                    'route' => 'manager.gift-cards.sell-log',
                    'icon' => 'bi bi-circle',
                    'can' => 'view-sell-log',
                ],
            ],
        ],

        // Sell Log
        [
            'text' => 'Sell Log',
            'route' => 'manager.orders',
            'icon' => 'bi bi-table',
            'can' => 'view-sell-log',
        ],

        // Accounts
        [
            'text' => 'Accounts',
            'icon' => 'bi bi-ui-checks-grid',
            'can' => ['view-game-accounts', 'manage-accounts', 'import-accounts'],
            'submenu' => [
                [
                    'text' => 'PlayStation Accounts',
                    'route' => 'manager.accounts',
                    'icon' => 'bi bi-circle',
                    'can' => ['view-game-accounts', 'manage-accounts'],
                ],
                [
                    'text' => 'Import Accounts',
                    'route' => 'manager.accounts.import-page',
                    'icon' => 'bi bi-circle',
                    'can' => 'import-accounts',
                ],
                [
                    'text' => 'Xbox Accounts',
                    'route' => 'manager.xbox-accounts',
                    'icon' => 'bi bi-circle',
                    'can' => 'xbox-enabled',
                ],
            ],
        ],

        // Traders (suppliers, purchase orders, payments)
        [
            'text' => 'Traders',
            'route' => 'manager.traders.index',
            'icon' => 'bi bi-truck',
            'can' => 'view-traders',
            'active' => ['manager/traders*', 'manager/purchase-orders*'],
        ],

        // Reports
        [
            'text' => 'Reports',
            'icon' => 'bi bi-clipboard-fill',
            'can' => 'view-reports',
            'submenu' => [
                [
                    'text' => 'Needs Return',
                    'route' => 'manager.orders.needs_return',
                    'icon' => 'bi bi-circle',
                ],
                [
                    'text' => 'Reported Issues',
                    'route' => 'manager.orders.has_problem',
                    'icon' => 'bi bi-circle',
                ],
                [
                    'text' => 'Solved',
                    'route' => 'manager.orders.solved',
                    'icon' => 'bi bi-circle',
                ],
                [
                    'text' => 'Archived',
                    'route' => 'manager.orders.archived',
                    'icon' => 'bi bi-circle',
                ],
            ],
        ],

        // Users
        [
            'text' => 'Users',
            'icon' => 'bi bi-clipboard-fill',
            'can' => 'manage-options',
            'submenu' => [
                [
                    'text' => 'All',
                    'route' => 'manager.users.index',
                    'icon' => 'bi bi-circle',
                ],
                [
                    'text' => 'Sales',
                    'route' => 'manager.users.sales',
                    'icon' => 'bi bi-circle',
                ],
                [
                    'text' => 'Account Managers',
                    'route' => 'manager.users.acc.managers',
                    'icon' => 'bi bi-circle',
                ],
                [
                    'text' => 'Accountants',
                    'route' => 'manager.users.accountants',
                    'icon' => 'bi bi-circle',
                ],
                [
                    'text' => 'Admins',
                    'route' => 'manager.users.admins',
                    'icon' => 'bi bi-circle',
                ],
                [
                    'text' => 'Call Center',
                    'route' => 'manager.users.call_center',
                    'icon' => 'bi bi-circle',
                ],
                [
                    'text' => 'Customers',
                    'route' => 'manager.users.customers',
                    'icon' => 'bi bi-circle',
                ],
            ],
        ],

        // Store Profiles
        [
            'text' => 'Stores Profiles',
            'route' => 'manager.storeProfiles.index',
            'icon' => 'bi bi-palette',
            'can' => 'manage-store-profiles',
        ],

        // Reviews
        [
            'text' => 'Reviews',
            'route' => 'manager.reviews.index',
            'icon' => 'bi bi-star',
            'can' => 'manage-reviews',
        ],

        // Device Services
        [
            'text' => 'Device Services',
            'icon' => 'bi bi-tools',
            'can' => 'manage-device-repairs',
            'submenu' => [
                [
                    'text' => 'All Repairs',
                    'route' => 'device-repairs.index',
                    'icon' => 'bi bi-circle',
                ],
                [
                    'text' => 'Add New Repair',
                    'route' => 'device-repairs.create',
                    'icon' => 'bi bi-circle',
                ],
                [
                    'text' => 'Received',
                    'url' => 'manager/device-repairs?status=received',
                    'icon' => 'bi bi-circle',
                ],
                [
                    'text' => 'Processing',
                    'url' => 'manager/device-repairs?status=processing',
                    'icon' => 'bi bi-circle',
                ],
                [
                    'text' => 'Ready',
                    'url' => 'manager/device-repairs?status=ready',
                    'icon' => 'bi bi-circle',
                ],
                [
                    'text' => 'Delivered',
                    'url' => 'manager/device-repairs?status=delivered',
                    'icon' => 'bi bi-circle',
                ],
            ],
        ],

        // Roles & Permissions
        [
            'text' => 'Roles & Permissions',
            'route' => 'manager.roles-permissions.index',
            'icon' => 'bi bi-shield-lock',
            'can' => 'manage-options',
        ],

        // Settings
        [
            'text' => 'Settings',
            'route' => 'settings.index',
            'icon' => 'bi bi-gear-fill',
            'can' => 'manage-options',
        ],

        // System Health Check
        [
            'text' => 'Health Check',
            'route' => 'manager.health-check',
            'icon' => 'bi bi-heart-pulse-fill',
            'can' => 'manage-options',
        ],
        // System Ops (backups + activity; also requires SYSTEM_OPS_PASSWORD)
        [
            'text' => 'System Ops',
            'route' => 'manager.system-ops.index',
            'icon' => 'bi bi-shield-lock-fill',
            'can' => 'manage-options',
        ],
    ],

    'navbar-left' => [

        // Games
        [
            'text' => 'Games',
            'icon' => 'bi bi-speedometer',
            'can' => 'manage-games',
            'submenu' => [
                [
                    'text' => 'Edit/Add Games',
                    'route' => 'manager.games',
                    'icon' => 'bi bi-circle',
                    'can' => 'edit-games',
                ],
                [
                    'text' => 'PS4 Games',
                    'route' => 'manager.games.ps4',
                    'icon' => 'bi bi-circle',
                ],
                [
                    'text' => 'WooCommerce eligible PS4',
                    'route' => 'manager.games.ps4.woocommerce',
                    'icon' => 'bi bi-circle',
                    'can' => 'manage-options',
                ],
                [
                    'text' => 'PS5 Games',
                    'route' => 'manager.games.ps5',
                    'icon' => 'bi bi-circle',
                ],
                [
                    'text' => 'Xbox Games',
                    'route' => 'manager.games.xbox',
                    'icon' => 'bi bi-circle',
                    'can' => 'xbox-enabled',
                ],
            ],
        ],

        // Subscriptions (navbar)
        [
            'text' => 'Subscriptions',
            'icon' => 'bi bi-calendar-check',
            'can' => 'manage-games',
            'submenu' => [
                [
                    'text' => 'Edit/Add Subscriptions',
                    'route' => 'manager.subscriptions',
                    'icon' => 'bi bi-circle',
                    'can' => 'edit-games',
                ],
                [
                    'text' => 'PS4 Subscriptions',
                    'route' => 'manager.subscriptions.ps4',
                    'icon' => 'bi bi-circle',
                ],
                [
                    'text' => 'PS5 Subscriptions',
                    'route' => 'manager.subscriptions.ps5',
                    'icon' => 'bi bi-circle',
                ],
                [
                    'text' => 'Xbox Subscriptions',
                    'route' => 'manager.subscriptions.xbox',
                    'icon' => 'bi bi-circle',
                    'can' => 'xbox-enabled',
                ],
            ],
        ],
    ],


    /*
    |--------------------------------------------------------------------------
    | Menu Filters
    |--------------------------------------------------------------------------
    |
    | Here we can modify the menu filters of the admin panel.
    |
    | For detailed instructions you can look the menu filters section here:
    | https://github.com/jeroennoten/Laravel-AdminLTE/wiki/Menu-Configuration
    |
    */

    'filters' => [
        JeroenNoten\LaravelAdminLte\Menu\Filters\GateFilter::class,
        JeroenNoten\LaravelAdminLte\Menu\Filters\HrefFilter::class,
        JeroenNoten\LaravelAdminLte\Menu\Filters\SearchFilter::class,
        JeroenNoten\LaravelAdminLte\Menu\Filters\ActiveFilter::class,
        JeroenNoten\LaravelAdminLte\Menu\Filters\ClassesFilter::class,
        JeroenNoten\LaravelAdminLte\Menu\Filters\LangFilter::class,
        JeroenNoten\LaravelAdminLte\Menu\Filters\DataFilter::class,
    ],

    /*
    |--------------------------------------------------------------------------
    | Plugins Initialization
    |--------------------------------------------------------------------------
    |
    | Here we can modify the plugins used inside the admin panel.
    |
    | For detailed instructions you can look the plugins section here:
    | https://github.com/jeroennoten/Laravel-AdminLTE/wiki/Plugins-Configuration
    |
    */

    'plugins' => [
        'Datatables' => [
            'active' => false,
            'files' => [
                [
                    'type' => 'js',
                    'asset' => false,
                    'location' => '//cdn.datatables.net/1.10.19/js/jquery.dataTables.min.js',
                ],
                [
                    'type' => 'js',
                    'asset' => false,
                    'location' => '//cdn.datatables.net/1.10.19/js/dataTables.bootstrap4.min.js',
                ],
                [
                    'type' => 'css',
                    'asset' => false,
                    'location' => '//cdn.datatables.net/1.10.19/css/dataTables.bootstrap4.min.css',
                ],
            ],
        ],
        'Select2' => [
            'active' => false,
            'files' => [
                [
                    'type' => 'js',
                    'asset' => false,
                    'location' => '//cdnjs.cloudflare.com/ajax/libs/select2/4.0.3/js/select2.min.js',
                ],
                [
                    'type' => 'css',
                    'asset' => false,
                    'location' => '//cdnjs.cloudflare.com/ajax/libs/select2/4.0.3/css/select2.css',
                ],
            ],
        ],
        'Chartjs' => [
            'active' => false,
            'files' => [
                [
                    'type' => 'js',
                    'asset' => false,
                    'location' => '//cdnjs.cloudflare.com/ajax/libs/Chart.js/2.7.0/Chart.bundle.min.js',
                ],
            ],
        ],
        'Sweetalert2' => [
            'active' => false,
            'files' => [
                [
                    'type' => 'js',
                    'asset' => false,
                    'location' => '//cdn.jsdelivr.net/npm/sweetalert2@8',
                ],
            ],
        ],
        'Pace' => [
            'active' => false,
            'files' => [
                [
                    'type' => 'css',
                    'asset' => false,
                    'location' => '//cdnjs.cloudflare.com/ajax/libs/pace/1.0.2/themes/blue/pace-theme-center-radar.min.css',
                ],
                [
                    'type' => 'js',
                    'asset' => false,
                    'location' => '//cdnjs.cloudflare.com/ajax/libs/pace/1.0.2/pace.min.js',
                ],
            ],
        ],
        'Summernote' => [
            'active' => false,
            'files' => [
                [
                    'type' => 'css',
                    'asset' => false,
                    'location' => '//cdn.jsdelivr.net/npm/summernote@0.8.20/dist/summernote-bs5.min.css',
                ],
                [
                    'type' => 'js',
                    'asset' => false,
                    'location' => '//cdn.jsdelivr.net/npm/summernote@0.8.20/dist/summernote-bs5.min.js',
                ],
            ],
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | IFrame
    |--------------------------------------------------------------------------
    |
    | Here we change the IFrame mode configuration. Note these changes will
    | only apply to the view that extends and enable the IFrame mode.
    |
    | For detailed instructions you can look the iframe mode section here:
    | https://github.com/jeroennoten/Laravel-AdminLTE/wiki/IFrame-Mode-Configuration
    |
    */

    'iframe' => [
        'default_tab' => [
            'url' => null,
            'title' => null,
        ],
        'buttons' => [
            'close' => true,
            'close_all' => true,
            'close_all_other' => true,
            'scroll_left' => true,
            'scroll_right' => true,
            'fullscreen' => true,
        ],
        'options' => [
            'loading_screen' => 1000,
            'auto_show_new_tab' => true,
            'use_navbar_items' => true,
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Livewire
    |--------------------------------------------------------------------------
    |
    | Here we can enable the Livewire support.
    |
    | For detailed instructions you can look the livewire here:
    | https://github.com/jeroennoten/Laravel-AdminLTE/wiki/Other-Configuration
    |
    */

    'livewire' => false,
];
