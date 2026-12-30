<?php

declare(strict_types=1);

/*
 * This file is part of the Thelia package.
 * http://www.thelia.net
 *
 * (c) OpenStudio <info@thelia.net>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace VirtualProductDelivery\Tests;

use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Thelia\Core\Event\Product\VirtualProductOrderDownloadResponseEvent;
use Thelia\Model\ConfigQuery;
use Thelia\Test\IntegrationTestCase;
use VirtualProductDelivery\EventListeners\VirtualProductEvents;

/**
 * The file a buyer paid for is kept by no cache, and an interrupted download can still go on.
 */
final class DownloadResponseTest extends IntegrationTestCase
{
    private const string DOCUMENT = 'virtual-product-download-test.txt';

    private string $path = '';

    protected function setUp(): void
    {
        parent::setUp();

        $library = ConfigQuery::read('documents_library_path');
        $directory = (null === $library ? THELIA_LOCAL_DIR.'media/documents' : THELIA_ROOT.$library).'/product';

        if (!is_dir($directory)) {
            mkdir($directory, 0777, true);
        }

        $this->path = $directory.'/'.self::DOCUMENT;
        file_put_contents($this->path, '0123456789');
    }

    protected function tearDown(): void
    {
        unlink($this->path);

        parent::tearDown();
    }

    public function testNoCacheKeepsTheFile(): void
    {
        $response = $this->download(Request::create('/account/order/download/1'));

        self::assertSame(Response::HTTP_OK, $response->getStatusCode());
        self::assertTrue($response->headers->hasCacheControlDirective('no-store'));
        self::assertTrue($response->headers->hasCacheControlDirective('private'));
        self::assertFalse($response->headers->hasCacheControlDirective('public'));
        self::assertSame('attachment; filename='.self::DOCUMENT, $response->headers->get('Content-Disposition'));
    }

    public function testAnInterruptedDownloadGoesOn(): void
    {
        $lastModified = (string) $this->download(Request::create('/account/order/download/1'))->headers->get('Last-Modified');

        $response = $this->download(Request::create('/account/order/download/1', server: ['HTTP_RANGE' => 'bytes=4-', 'HTTP_IF_RANGE' => $lastModified]));

        self::assertSame(Response::HTTP_PARTIAL_CONTENT, $response->getStatusCode());
        self::assertSame('bytes 4-9/10', $response->headers->get('Content-Range'));
        self::assertSame('6', $response->headers->get('Content-Length'));
    }

    private function download(Request $request): BinaryFileResponse
    {
        $fixtures = $this->createFixtureFactory();
        $orderProduct = $fixtures->orderProduct($fixtures->order());
        $orderProduct->setVirtual(1)->setVirtualDocument(self::DOCUMENT);

        $event = new VirtualProductOrderDownloadResponseEvent($orderProduct);
        (new VirtualProductEvents())->download($event);
        $response = $event->getResponse();

        self::assertInstanceOf(BinaryFileResponse::class, $response);

        return $response->prepare($request);
    }
}
