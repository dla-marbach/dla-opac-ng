<?php

namespace Dla\DlaOpacNg\Tests\Unit\Ajax;

use Dla\DlaOpacNg\Ajax\Completion;
use Dla\DlaOpacNg\Tests\Support\MockSolrServerProcess;
use PHPUnit\Framework\Attributes\Test;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

/**
 * Tests the word completion endpoint against the Solr mock server replaying recorded suggest responses
 * (dictionary "text", Tests/Fixtures/Solr/cassettes/typo3).
 */
class CompletionTest extends UnitTestCase
{
    private static ?MockSolrServerProcess $mockSolr = null;

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        self::$mockSolr = MockSolrServerProcess::start();
    }

    protected function setUp(): void
    {
        parent::setUp();
        putenv('SOLR_HOST=' . self::$mockSolr->getBaseUrl());
        putenv('SOLR_CORE=internformat');
    }

    private function complete(string $text): array
    {
        $request = $this->createMock(ServerRequestInterface::class);
        $request->method('getQueryParams')->willReturn([Completion::PARAMETER => $text]);
        $handler = $this->createMock(RequestHandlerInterface::class);
        $handler->expects(self::never())->method('handle');

        $response = (new Completion())->process($request, $handler);

        return json_decode((string)$response->getBody(), true);
    }

    #[Test]
    public function wordBeginningReturnsCompletionsInSolrOrder(): void
    {
        self::assertSame('schachnovelle', $this->complete('schachn')[0]);
    }

    #[Test]
    public function precedingWordsAreUsedAsContext(): void
    {
        self::assertSame('rilke kafka', $this->complete('rilke kaf')[0]);
    }

    #[Test]
    public function unknownWordReturnsEmptyList(): void
    {
        self::assertSame([], $this->complete('zzznoresultzzz'));
    }

    #[Test]
    public function blankTextReturnsEmptyListWithoutCallingSolr(): void
    {
        putenv('SOLR_HOST=http://127.0.0.1:9/solr/');
        self::assertSame([], $this->complete('  '));
    }

    #[Test]
    public function requestWithoutParameterIsPassedOn(): void
    {
        $request = $this->createMock(ServerRequestInterface::class);
        $request->method('getQueryParams')->willReturn(['q' => 'schachn']);
        $response = $this->createMock(ResponseInterface::class);
        $handler = $this->createMock(RequestHandlerInterface::class);
        $handler->expects(self::once())->method('handle')->willReturn($response);

        self::assertSame($response, (new Completion())->process($request, $handler));
    }
}
