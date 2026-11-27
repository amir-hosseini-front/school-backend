<?php

// ماژول هجدهم: اداری و گردش کار
return [
    'name' => 'Workflow',
    'permissions' => ['workflow.view', 'workflow.manage', 'workflow.use'],
    'roles' => [
        'admin' => ['*'],
        'deputy' => ['workflow.view', 'workflow.manage', 'workflow.use'],
        'accountant' => ['workflow.view', 'workflow.use'],
        'teacher' => ['workflow.use'],
        'counselor' => ['workflow.use'],
    ],
];
