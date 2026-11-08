<?php

/*
|--------------------------------------------------------------------------
| Trusted Proxies
|--------------------------------------------------------------------------
|
| Every visitor reaches the API through Cloudflare, so PHP sees a Cloudflare
| address as the caller. Only a request that really comes from one of these
| ranges may name the visitor in X-Forwarded-For. Anyone else gets their own
| address, whatever they send, and the per-IP rate limits depend on that.
|
| These are Cloudflare's published ranges. Never put "*" here. The scheduled
| cloudflare:check-ranges command reports when they stop matching the lists
| at cloudflare.com/ips, and a missing range is safe: those visitors just
| share a rate limit with everyone on that Cloudflare address.
|
*/

return [

    'proxies' => [
        '173.245.48.0/20',
        '103.21.244.0/22',
        '103.22.200.0/22',
        '103.31.4.0/22',
        '141.101.64.0/18',
        '108.162.192.0/18',
        '190.93.240.0/20',
        '188.114.96.0/20',
        '197.234.240.0/22',
        '198.41.128.0/17',
        '162.158.0.0/15',
        '104.16.0.0/13',
        '104.24.0.0/14',
        '172.64.0.0/13',
        '131.0.72.0/22',
        '2400:cb00::/32',
        '2606:4700::/32',
        '2803:f800::/32',
        '2405:b500::/32',
        '2405:8100::/32',
        '2a06:98c0::/29',
        '2c0f:f248::/32',
    ],

];
