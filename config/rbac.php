<?php

return [
    'guard' => 'web',

    /*
    |--------------------------------------------------------------------------
    | Permissions for modules currently present in Modules/
    |--------------------------------------------------------------------------
    |
    | Permission names are kept aligned with route middleware and frontend
    | menu access keys. Run PermissionSeeder after changing this list.
    |
    */
    'modules' => [
        'dashboard' => ['view'],

        'users' => ['read', 'create', 'update', 'delete'],
        'roles' => ['read', 'create', 'update', 'delete'],
        'groups' => ['read', 'create', 'update', 'delete', 'assign_users'],

        'projects' => ['read', 'create', 'update', 'delete'],
        'wbs' => ['read', 'create', 'update', 'delete'],
        'tasks' => ['read', 'create', 'update', 'delete'],
        'contracts' => ['read', 'create', 'update', 'delete'],
        'contractors' => ['read', 'create', 'update', 'delete'],
        'budget' => ['read', 'create', 'update', 'delete'],
        'pettycash' => ['read', 'create', 'update', 'delete'],
        'document' => ['read', 'create', 'delete'],
        'companies' => ['read'],

        'warehouse' => ['read'],
        'Material' => ['read', 'create', 'update', 'delete'],
        'categories' => ['read', 'create', 'update', 'delete'],
        'transactions' => ['read', 'create', 'delete'],
        'stock' => ['view'],
        'low-stock' => ['view'],
        'consumption' => ['view'],

        'system_settings' => ['manage_database', 'manage_general'],
        'warehouse_gtrabar' => [
            'view',
            'manage',
            'stock_view',
            'equipment_view',
            'equipment_manage',
            'part_trace_view',
            'part_trace_manage',
        ],
    ],

    'labels' => [
        'module_names' => [
            'dashboard' => 'داشبورد',
            'users' => 'مدیریت کاربران',
            'roles' => 'نقش‌ها',
            'groups' => 'گروه‌های کاربری',
            'projects' => 'پروژه‌ها',
            'wbs' => 'ساختار شکست کار',
            'tasks' => 'تسک‌ها',
            'contracts' => 'قراردادها',
            'contractors' => 'پیمانکاران',
            'budget' => 'بودجه',
            'pettycash' => 'تنخواه‌گردان',
            'document' => 'اسناد و مدارک',
            'companies' => 'شرکت‌ها',
            'warehouse' => 'انبار',
            'Material' => 'کالاها',
            'categories' => 'دسته‌بندی کالا',
            'transactions' => 'تراکنش‌های انبار',
            'stock' => 'گزارش موجودی',
            'low-stock' => 'گزارش موجودی کم',
            'consumption' => 'گزارش مصرف',
            'system_settings' => 'تنظیمات سامانه',
            'warehouse_gtrabar' => 'انبار گسترابر',
        ],

        'actions' => [
            'read' => 'مشاهده',
            'view' => 'نمایش',
            'create' => 'ایجاد',
            'update' => 'ویرایش',
            'delete' => 'حذف',
            'manage' => 'مدیریت',
            'assign_users' => 'اختصاص کاربران',
            'manage_database' => 'مدیریت اتصال‌های پایگاه‌داده',
            'manage_general' => 'مدیریت تنظیمات عمومی',
            'stock_view' => 'مشاهده موجودی',
            'equipment_view' => 'مشاهده تجهیزات',
            'equipment_manage' => 'مدیریت تجهیزات',
            'part_trace_view' => 'مشاهده ردیابی قطعات',
            'part_trace_manage' => 'مدیریت ردیابی قطعات',
        ],
    ],
];
