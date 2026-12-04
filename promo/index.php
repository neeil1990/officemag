<?php

require($_SERVER["DOCUMENT_ROOT"]."/bitrix/header.php");

/**
 * @global CMain $APPLICATION
 * @global CMain $USER
 */

use Bitrix\Main\Application;
use Bitrix\Main\Loader;
use Bitrix\Main\Type\DateTime;
use Bitrix\Sale\Internals\DiscountCouponTable;
use Bitrix\Sale\Internals\DiscountTable;

$holdTimeSeconds = 3600;       // 1 час
$validCheckSeconds = 3 * 3600; // 3 часа
$flashKey = 'PROMO_PAGE_FLASH';

$context = Application::getInstance()->getContext();
$request = $context->getRequest();
$session = Application::getInstance()->getSession();

if ($USER->IsAuthorized() && $request->isPost() && check_bitrix_sessid()) {
    $flashData = [];

    if (!Loader::includeModule('sale')) {
        $flashData = [
                'TYPE' => 'ERROR',
                'MESSAGE' => 'Модуль интернет-магазина не подключен.',
        ];
    } else {
        $userId = (int)$USER->GetID();
        $action = (string)$request->getPost('action');

        $discountsMap = [];
        $resDiscounts = DiscountTable::getList([
                'select' => ['ID', 'XML_ID'],
                'filter' => ['%=XML_ID' => 'RANDOM_PROMO_%', '=ACTIVE' => 'Y'],
        ]);
        while ($row = $resDiscounts->fetch()) {
            $percent = (int)str_replace('RANDOM_PROMO_', '', $row['XML_ID']);
            if ($percent >= 1 && $percent <= 50) {
                $discountsMap[(int)$row['ID']] = $percent;
            }
        }

        if (empty($discountsMap)) {
            $flashData = [
                    'TYPE' => 'ERROR',
                    'MESSAGE' => 'Правила скидок не настроены.',
            ];
        } elseif ($action === 'generate') {
            $hourAgo = DateTime::createFromTimestamp(time() - $holdTimeSeconds);

            $existingCoupon = DiscountCouponTable::getList([
                    'select' => ['COUPON', 'DISCOUNT_ID', 'DATE_CREATE'],
                    'filter' => [
                            '@DISCOUNT_ID' => array_keys($discountsMap),
                            '=USER_ID' => $userId,
                            '=ACTIVE' => 'Y',
                            '>=DATE_CREATE' => $hourAgo,
                    ],
                    'order' => ['ID' => 'DESC'],
                    'limit' => 1,
            ])->fetch();

            if ($existingCoupon) {
                $code = htmlspecialcharsbx($existingCoupon['COUPON']);
                $percent = $discountsMap[(int)$existingCoupon['DISCOUNT_ID']];
                $flashData = [
                        'TYPE' => 'OK',
                        'MESSAGE' => "Ваш промокод {$percent}%: {$code}",
                ];
            } else {
                $randomDiscountId = array_rand($discountsMap);
                $percent = $discountsMap[$randomDiscountId];
                $generatedCode = DiscountCouponTable::generateCoupon(true);

                $fields = [
                        'DISCOUNT_ID' => $randomDiscountId,
                        'COUPON'      => $generatedCode,
                        'ACTIVE'      => 'Y',
                        'TYPE'        => DiscountCouponTable::TYPE_ONE_ORDER,
                        'MAX_USE'     => 1,
                        'USER_ID'     => $userId,
                        'ACTIVE_FROM' => new DateTime(),
                        'ACTIVE_TO'   => DateTime::createFromTimestamp(time() + $validCheckSeconds),
                        'DESCRIPTION' => "Случайная скидка {$percent}% (User ID: {$userId})",
                ];

                $result = DiscountCouponTable::add($fields);

                if ($result->isSuccess()) {
                    $code = htmlspecialcharsbx($generatedCode);
                    $flashData = [
                            'TYPE' => 'OK',
                            'MESSAGE' => "Ваша скидка: {$percent}%. Уникальный промокод: {$code}",
                    ];
                } else {
                    $flashData = [
                            'TYPE' => 'ERROR',
                            'MESSAGE' => implode('<br>', $result->getErrorMessages()),
                    ];
                }
            }
        }

        elseif ($action === 'check') {
            $inputCode = trim((string)$request->getPost('coupon_code'));
            $threeHoursAgoTimestamp = time() - $validCheckSeconds;

            $couponData = null;
            if ($inputCode !== '') {
                $couponData = DiscountCouponTable::getList([
                        'select' => ['COUPON', 'DISCOUNT_ID', 'USER_ID', 'DATE_CREATE', 'ACTIVE'],
                        'filter' => [
                                '=COUPON' => $inputCode,
                                '@DISCOUNT_ID' => array_keys($discountsMap),
                        ],
                        'limit' => 1,
                ])->fetch();
            }

            if (
                    !$couponData ||
                    $couponData['ACTIVE'] !== 'Y' ||
                    (int)$couponData['USER_ID'] !== $userId ||
                    $couponData['DATE_CREATE']->getTimestamp() < $threeHoursAgoTimestamp
            ) {
                $flashData = [
                        'TYPE' => 'ERROR',
                        'MESSAGE' => 'Скидка недоступна',
                ];
            } else {
                $percent = $discountsMap[(int)$couponData['DISCOUNT_ID']];
                $code = htmlspecialcharsbx($couponData['COUPON']);
                $flashData = [
                        'TYPE' => 'OK',
                        'MESSAGE' => "Промокод {$code} действителен. Значение вашей скидки: {$percent}%",
                ];
            }
        }
    }

    $session->set($flashKey, $flashData);
    LocalRedirect($APPLICATION->GetCurPage());
}

$APPLICATION->SetTitle("Получить персональный промокод");
?>

<div class="promo-container">

    <?php if ($USER->IsAuthorized()): ?>
        <?php
        if ($session->has($flashKey)) {
            $flash = $session->get($flashKey);
            $session->remove($flashKey);

            ShowMessage([
                    'TYPE' => $flash['TYPE'],
                    'MESSAGE' => $flash['MESSAGE'],
            ]);
        }
        ?>

        <div class="promo-block">
            <form method="post">
                <?= bitrix_sessid_post() ?>
                <input type="hidden" name="action" value="generate">
                <button type="submit" class="btn btn-primary">Получить скидку</button>
            </form>
        </div>

        <hr>

        <div class="promo-block">
            <form method="post">
                <?= bitrix_sessid_post() ?>
                <input type="hidden" name="action" value="check">
                <div style="margin-bottom: 12px;">
                    <label for="coupon_code">Введите промокод:</label><br>
                    <input
                            type="text"
                            id="coupon_code"
                            name="coupon_code"
                            placeholder="Например, SL-XXXXX-XXXXXXX"
                            required
                            style="padding: 6px 10px; width: 280px;"
                    >
                </div>
                <button type="submit" class="btn btn-secondary">Проверить скидку</button>
            </form>
        </div>
    <?php endif; ?>
</div>

<?php
require($_SERVER["DOCUMENT_ROOT"]."/bitrix/footer.php");
?>
