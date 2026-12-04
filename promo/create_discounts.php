<?php
require($_SERVER["DOCUMENT_ROOT"]."/bitrix/modules/main/include/prolog_before.php");

/**
 * @global CMain $APPLICATION
 * @global CMain $USER
 */

if (!$USER->IsAdmin()) {
    die('Доступ запрещен');
}

\Bitrix\Main\Loader::includeModule('sale');

$siteId = 's1';

for ($percent = 1; $percent <= 50; $percent++) {
    $xmlId = 'RANDOM_PROMO_' . $percent;

    $exists = \CSaleDiscount::GetList([], ['XML_ID' => $xmlId])->Fetch();
    if ($exists) {
        continue;
    }

    $fields = [
        'LID' => $siteId,
        'NAME' => "Случайная промо-скидка {$percent}%",
        'XML_ID' => $xmlId,
        'ACTIVE' => 'Y',
        'SORT' => 100,
        'PRIORITY' => 1,
        'LAST_DISCOUNT' => 'Y',
        'USER_GROUPS' => [1, 6, 7],
        'CONDITIONS' => [
            'CLASS_ID' => 'CondGroup',
            'DATA' => ['All' => 'AND', 'True' => 'True'],
            'CHILDREN' => [],
        ],
        'ACTIONS' => [
            'CLASS_ID' => 'CondGroup',
            'DATA' => ['All' => 'AND'],
            'CHILDREN' => [
                [
                    'CLASS_ID' => 'ActSaleBsktGrp',
                    'DATA' => [
                        'Type' => 'Discount',
                        'Value' => $percent,
                        'Unit' => 'Perc',
                        'Max' => 0,
                        'All' => 'AND',
                        'True' => 'True',
                    ],
                    'CHILDREN' => [],
                ],
            ],
        ],
    ];

    $discountId = CSaleDiscount::Add($fields);
    if (!$discountId)
    {
        $exception = $APPLICATION->GetException();
        echo $exception ? $exception->GetString() : 'Не удалось создать правило корзины';
    }
}


