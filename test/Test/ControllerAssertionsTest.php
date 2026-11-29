<?php

declare(strict_types=1);

namespace JieldTest\Test;

use Jield\Test\PHPUnit\Controller\AbstractHttpControllerTestCase;
use Laminas\Http\PhpEnvironment\Request;
use Laminas\Http\PhpEnvironment\Response;
use PHPUnit\Framework\ExpectationFailedException;
use PHPUnit\Framework\TestCase;

final class ControllerAssertionsTest extends TestCase
{
    public function testHeaderAssertionsCheckEveryRepeatedValue(): void
    {
        $response = new Response();
        $response->getHeaders()->addHeaderLine('Set-Cookie', 'first=one');
        $response->getHeaders()->addHeaderLine('Set-Cookie', 'second=two');
        $helper = $this->helper($response);

        $helper->assertResponseHeaderContains('Set-Cookie', 'second=two');
        $helper->assertNotResponseHeaderContains('Set-Cookie', 'missing=value');
        $helper->assertResponseHeaderRegex('Set-Cookie', '/^second=/');
    }

    public function testMissingHeadersProduceAssertionFailures(): void
    {
        $helper = $this->helper(new Response());
        $this->expectException(ExpectationFailedException::class);
        $helper->assertResponseHeaderContains('X-Missing', 'value');
    }

    public function testRedirectAssertionsReadTheLocationHeader(): void
    {
        $response = new Response();
        $response->getHeaders()->addHeaderLine('Location', '/next');
        $helper = $this->helper($response);

        $helper->assertRedirectTo('/next');
        $helper->assertNotRedirectTo('/other');
        $helper->assertRedirectRegex('~^/next$~');
        $helper->assertNotRedirectRegex('~^/other$~');
    }

    public function testControllerUrlSetsRequestPathAndMergesQueryParameters(): void
    {
        $helper = new class ('fixture') extends AbstractHttpControllerTestCase {
            private ?Request $request = null;

            public function getRequest(): Request
            {
                return $this->request ??= new Request();
            }
        };

        $url = '/items%2Fdetails?filter%5Bname%5D=two+words&limit=10';
        $helper->url($url, Request::METHOD_GET, ['limit' => 5]);
        $request = $helper->getRequest();

        self::assertSame($url, $request->getUriString());
        self::assertSame('/items%2Fdetails', $request->getRequestUri());
        self::assertSame(['filter' => ['name' => 'two words'], 'limit' => 5], $request->getQuery()->toArray());
    }

    private function helper(Response $response): AbstractHttpControllerTestCase
    {
        $helper = new class ('fixture') extends AbstractHttpControllerTestCase {
            public Response $fixture;

            public function getResponse(): Response
            {
                return $this->fixture;
            }
        };
        $helper->fixture = $response;
        return $helper;
    }
}
