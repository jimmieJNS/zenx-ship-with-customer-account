<?php
if (!defined('IS_ADMIN_FLAG') && PHP_SAPI !== 'cli') { die('Illegal Access'); }
if (!defined('FILENAME_ZENX_SHIP_ACCOUNTS')) define('FILENAME_ZENX_SHIP_ACCOUNTS', 'zenx_ship_accounts');
if (!defined('TABLE_ZENX_SHIP_ACCOUNTS')) define('TABLE_ZENX_SHIP_ACCOUNTS', DB_PREFIX . 'zenx_ship_accounts');
if (!defined('TABLE_ZENX_SHIP_ACCOUNT_ORDERS')) define('TABLE_ZENX_SHIP_ACCOUNT_ORDERS', DB_PREFIX . 'zenx_ship_account_orders');
