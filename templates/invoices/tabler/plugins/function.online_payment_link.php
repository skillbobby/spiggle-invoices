<?php

require_once __DIR__ . '/../../../../include/payment_gateways.php';

function smarty_function_online_payment_link($params, $_unused = null) {
    echo si_render_online_payment_links($params);
}
