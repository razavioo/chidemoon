<?php
// Offline deployment smoke test. Never generate analytics or merchant clicks.
if ( PHP_SAPI !== 'cli' ) { exit; }
require '/var/www/html/wp-load.php';
$_SERVER['REQUEST_METHOD'] = 'GET';
$product = 'https://www.digikala.com/product/dkp-12555716/sample/?product_id=12555716&variant_id=67204890';
$target = 'https://www.digikala.com/product/dkp-12555716/?variant_id=67204890&affid=test';
$class = Chidemoon_Core_Affiliate::class;
$call = static function ( $method, ...$args ) use ( $class ) {
    $ref = new ReflectionMethod( $class, $method );
    $ref->setAccessible( true );
    return $ref->invoke( null, ...$args );
};
foreach ( [ str_replace('12555716','1',$target), str_replace('67204890','2',$target), explode('&',$target)[0] ] as $bad ) {
    if ( $call('matches_mobile_purchase', $bad, $product) ) { exit(1); }
}
$short = $call('marketplace_tracking_url', $product);
parse_str(wp_parse_url($short, PHP_URL_QUERY), $params);
if ( ($params['p'] ?? '') !== explode('&',$target)[0] ) { exit(2); }
$click = 'https://publisher.affilio.ir/click?utm_signature=test&utm_data=test&p=' . rawurlencode($params['p']);
$steps = [ $short => $click, $click => $target ];
add_filter('pre_http_request', static function ($pre, $args, $url) use (&$steps) {
    if ($url !== array_key_first($steps) || $args['redirection'] !== 0) { exit(3); }
    return ['response'=>['code'=>302], 'headers'=>['location'=>array_shift($steps)]];
}, 1, 3);
$passed = false;
register_shutdown_function(static function () use (&$passed) {
    if (!$passed) { exit(4); }
});
add_filter('wp_redirect', static function ($url, $status) use ($target, &$passed, &$steps) {
    $passed = !$steps && $url === $target && $status === 302;
    if ($passed) { echo "Mobile affiliate redirect OK\n"; }
    return false;
}, 99, 2);
$call('mobile_affilio_link', $short, $product);
