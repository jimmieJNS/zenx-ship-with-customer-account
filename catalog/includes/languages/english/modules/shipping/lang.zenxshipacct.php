<?php
if (!defined('IS_ADMIN_FLAG') && PHP_SAPI !== 'cli') { die('Illegal Access'); }
$define = [
    'MODULE_SHIPPING_ZENXSHIPACCT_TEXT_TITLE' => 'Ship on my account',
    'MODULE_SHIPPING_ZENXSHIPACCT_TEXT_DESCRIPTION' => 'Ship on the customer saved carrier account; no shipping charge at checkout.',
];
return $define;
