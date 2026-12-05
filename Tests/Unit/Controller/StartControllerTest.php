<?php

declare(strict_types=1);

namespace Dla\DlaOpacNg\Tests\Unit\Controller;

use Dla\DlaOpacNg\Controller\StartController;
use PHPUnit\Framework\Attributes\Test;
use Psr\Http\Message\UriInterface;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Http\Uri;
use TYPO3\CMS\Core\Log\LogManagerInterface;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\Entity\SiteLanguage;
use TYPO3\CMS\Extbase\Mvc\ExtbaseRequestParameters;
use TYPO3\CMS\Extbase\Mvc\Request;
use TYPO3\CMS\Extbase\Mvc\Web\Routing\UriBuilder;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

/**
 * Startseite des Katalogs (Plugin DlaStart): alte Links mit Suchparametern leiten auf die Trefferliste weiter,
 * sonst Startzustand der Instant Search mit den Pfaden der Trefferliste je Sprache.
 */
class StartControllerTest extends UnitTestCase
{
    private function createController(array $queryParams, ?Site $site = null): StartController
    {
        $logManager = $this->createStub(LogManagerInterface::class);
        $logManager->method('getLogger')->willReturn($this->createStub(\Psr\Log\LoggerInterface::class));
        $controller = new class ($logManager) extends StartController {
            /** Seiten-URIs ohne Datenbank: Basis der Sprache + Slug */
            protected function pageUri(Site $site, int $pageUid, SiteLanguage $language): ?UriInterface
            {
                $slugs = [0 => [2 => 'katalog/', 3 => 'find/'], 1 => [2 => 'catalogue/', 3 => 'catalogue/find/']];
                $slug = $slugs[$language->getLanguageId()][$pageUid] ?? null;
                return $slug === null ? null : new Uri(rtrim((string)$language->getBase(), '/') . '/' . $slug);
            }

            public function callLanguagePaths(int $startUid, int $listUid): array
            {
                return $this->languagePaths($startUid, $listUid);
            }
        };

        $parameters = (new ExtbaseRequestParameters())
            ->setControllerExtensionName('DlaOpacNg')
            ->setPluginName('DlaStart')
            ->setControllerName('Start')
            ->setControllerActionName('start');
        $serverRequest = (new ServerRequest('https://example.org/katalog'))
            ->withQueryParams($queryParams)
            ->withAttribute('extbase', $parameters);
        if ($site !== null) {
            $serverRequest = $serverRequest->withAttribute('site', $site);
        }
        $this->setProperty($controller, 'request', new Request($serverRequest));
        $this->setProperty($controller, 'settings', ['indexPageUid' => '3']);

        return $controller;
    }

    private function setProperty(object $object, string $name, mixed $value): void
    {
        $reflection = new \ReflectionProperty(StartController::class, $name);
        $reflection->setAccessible(true);
        $reflection->setValue($object, $value);
    }

    #[Test]
    public function startActionRedirectsSearchParametersToSearchPage(): void
    {
        $controller = $this->createController(['tx_find_find' => ['q' => ['default' => 'Kafka']]]);

        $uriBuilder = $this->createMock(UriBuilder::class);
        $uriBuilder->method('reset')->willReturnSelf();
        $uriBuilder->expects(self::once())->method('setTargetPageUid')->with(3)->willReturnSelf();
        $uriBuilder->expects(self::once())->method('setArguments')
            ->with(['tx_find_find' => ['q' => ['default' => 'Kafka']]])->willReturnSelf();
        $uriBuilder->method('setCreateAbsoluteUri')->willReturnSelf();
        $uriBuilder->method('build')->willReturn('https://example.org/find?tx_find_find%5Bq%5D%5Bdefault%5D=Kafka');
        $this->setProperty($controller, 'uriBuilder', $uriBuilder);

        $response = $controller->startAction();

        self::assertSame(301, $response->getStatusCode());
        self::assertSame('https://example.org/find?tx_find_find%5Bq%5D%5Bdefault%5D=Kafka', $response->getHeaderLine('Location'));
    }

    #[Test]
    public function languagePathsMapStartPageToSearchPagePerLanguage(): void
    {
        $site = new Site('main', 1, [
            'base' => 'https://example.org/',
            'languages' => [
                ['languageId' => 0, 'title' => 'Deutsch', 'base' => '/', 'locale' => 'de_DE.UTF-8'],
                ['languageId' => 1, 'title' => 'English', 'base' => '/en/', 'locale' => 'en_US.UTF-8'],
            ],
        ]);

        $paths = $this->createController([], $site)->callLanguagePaths(2, 3);

        self::assertSame(['/katalog' => '/find', '/en/catalogue' => '/en/catalogue/find'], $paths);
    }

    #[Test]
    public function languagePathsAreEmptyWithoutSite(): void
    {
        self::assertSame([], $this->createController([])->callLanguagePaths(2, 3));
    }
}
