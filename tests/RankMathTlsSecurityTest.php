<?php

namespace hexa_package_wordpress_seo\Tests;

use hexa_core\Security\Http\OutboundHttpRequest;
use hexa_core\Security\Http\OutboundHttpResponse;
use hexa_core\Security\Http\OutboundUrlGuard;
use hexa_core\Security\Http\SafeOutboundHttpClient;
use hexa_package_wordpress_seo\Services\Indexability\PublicUrlInspector;
use Tests\TestCase;

final class RankMathTlsSecurityTest extends TestCase
{
    public function test_served_page_fetch_keeps_tls_certificate_verification_enabled(): void
    {
        $requests = [];
        $this->app->instance(SafeOutboundHttpClient::class, new SafeOutboundHttpClient(
            new OutboundUrlGuard(static fn () => ['93.184.216.34']),
            static function (OutboundHttpRequest $request) use (&$requests): OutboundHttpResponse {
                $requests[] = $request;
                if ($request->target->host === 'start.example.org') {
                    return new OutboundHttpResponse(302, ['Location' => 'https://end.example.org/final'], '');
                }

                return new OutboundHttpResponse(200, ['Content-Type' => 'text/html'], '<html><title>Final</title></html>');
            },
        ));
        $inspector = $this->app->make(PublicUrlInspector::class);
        $url = 'https://start.example.org/';
        $second = 'https://end.example.org/also';
        $results = $inspector->inspectMany([$url, $second], ['headers' => ['Authorization' => 'Bearer example']]);

        self::assertSame([$url, $second], array_keys($results));
        self::assertSame('https://end.example.org/final', $results[$url]['final_url']);
        self::assertSame(['https://end.example.org/final'], $results[$url]['redirect_history']);
        self::assertSame([302], $results[$url]['redirect_status_history']);
        self::assertSame(200, $results[$second]['status_code']);
        self::assertCount(3, $requests);
        self::assertSame('Bearer example', $requests[0]->headers['Authorization']);
        self::assertArrayNotHasKey('Authorization', $requests[2]->headers);
        self::assertTrue($requests[2]->curlOptions()[CURLOPT_SSL_VERIFYPEER]);
        self::assertSame(2, $requests[2]->curlOptions()[CURLOPT_SSL_VERIFYHOST]);

        self::assertFalse($inspector->inspect('http://127.0.0.1/')['success']);
        self::assertCount(3, $requests);

        $pages = (string) file_get_contents(dirname(__DIR__).'/src/Services/RankMathPageService.php');
        self::assertStringContainsString('$this->inspector->inspectMany(', $pages);
        self::assertStringNotContainsString('sslverify', $pages);
    }
}
