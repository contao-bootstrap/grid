<?php

declare(strict_types=1);

namespace ContaoBootstrap\Grid\Tests\Listener\Dca;

use Contao\CoreBundle\Csrf\ContaoCsrfTokenManager;
use Contao\CoreBundle\Exception\RedirectResponseException;
use Contao\CoreBundle\Framework\Adapter;
use Contao\CoreBundle\Framework\ContaoFramework;
use Contao\DataContainer;
use ContaoBootstrap\Grid\Listener\Dca\BackendViewTeaserListener;
use ContaoBootstrap\Grid\View\BackendViewTeaser;
use Doctrine\DBAL\Connection;
use Netzmacht\Contao\Toolkit\Dca\DcaManager;
use Netzmacht\Contao\Toolkit\Dca\Definition;
use Netzmacht\Contao\Toolkit\View\Assets\AssetsManager;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Attribute\AttributeBag;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Twig\Environment;
use Twig\Loader\LoaderInterface;

use function time;

final class BackendViewTeaserListenerTest extends TestCase
{
    private const MONTH = 2592000;

    private const REAPPEAR_AFTER = [self::MONTH, 2 * self::MONTH];

    private AttributeBag $bag;

    private Adapter&MockObject $message;

    private Connection&MockObject $connection;

    private ContaoCsrfTokenManager&MockObject $tokenManager;

    private BackendViewTeaser $teaser;

    #[\Override]
    protected function setUp(): void
    {
        $this->bag = new AttributeBag();
        $this->bag->setName('contao_backend');

        $this->message      = $this->createMock(Adapter::class);
        $this->connection   = $this->createMock(Connection::class);
        $this->tokenManager = $this->createMock(ContaoCsrfTokenManager::class);
        $this->tokenManager->method('getDefaultTokenValue')->willReturn('abc');
        $this->teaser = new BackendViewTeaser();
    }

    public function testPlacesNoticeInListViewTemplate(): void
    {
        $this->connection->method('fetchOne')->willReturn(1);
        $this->message->expects(self::never())->method('__call');

        $this->listener($this->request('/contao?do=article&table=tl_content&id=5'), listViewTemplate: true)(
            $this->dataContainer(5),
        );

        self::assertSame('<teaser>', $this->teaser->take());
    }

    public function testShowsNoticeAsMessageWithoutListViewTemplate(): void
    {
        $this->connection->method('fetchOne')->willReturn(1);
        $this->message->expects(self::once())->method('__call')->with('addRaw', ['<teaser>']);

        $this->listener($this->request('/contao?do=article&table=tl_content&id=5'))($this->dataContainer(5));

        self::assertSame('', $this->teaser->take());
    }

    public function testPassesHideUrlWithToken(): void
    {
        $this->connection->method('fetchOne')->willReturn(1);

        $twig = $this->createMock(Environment::class);
        $twig->expects(self::once())
            ->method('render')
            ->with(
                '@Contao/backend/backend_view_teaser.html.twig',
                ['hide_url' => '/contao?do=article&table=tl_content&id=5&bs_backend_view_teaser=hide&token=abc'],
            )
            ->willReturn('<teaser>');

        $this->listener($this->request('/contao?do=article&table=tl_content&id=5'), twig: $twig)(
            $this->dataContainer(5),
        );
    }

    public function testShowsNoNoticeWithoutGrid(): void
    {
        $this->connection->method('fetchOne')->willReturn(0);
        $this->message->expects(self::never())->method('__call');

        $this->listener($this->request('/contao?do=article&table=tl_content&id=5'))($this->dataContainer(5));
    }

    public function testShowsNoNoticeIfBackendViewIsInstalled(): void
    {
        $this->connection->expects(self::never())->method('fetchOne');
        $this->message->expects(self::never())->method('__call');

        $this->listener($this->request('/contao?do=article&table=tl_content&id=5'), backendViewInstalled: true)(
            $this->dataContainer(5),
        );
    }

    public function testShowsNoNoticeInEditView(): void
    {
        $this->connection->expects(self::never())->method('fetchOne');
        $this->message->expects(self::never())->method('__call');

        $this->listener($this->request('/contao?do=article&table=tl_content&id=5&act=edit'))($this->dataContainer(5));
    }

    /** @return iterable<string, array{int, int, bool}> */
    public static function dismissalProvider(): iterable
    {
        yield 'first dismissal, within a month' => [1, time() - self::MONTH + 60, false];
        yield 'first dismissal, after a month' => [1, time() - self::MONTH - 1, true];
        yield 'second dismissal, after a month' => [2, time() - self::MONTH - 1, false];
        yield 'second dismissal, after two months' => [2, time() - 2 * self::MONTH - 1, true];
        yield 'third dismissal, hidden for good' => [3, time() - 10 * self::MONTH, false];
    }

    #[DataProvider('dismissalProvider')]
    public function testReappearsAfterDismissal(int $dismissed, int $hiddenAt, bool $shown): void
    {
        $request = $this->request('/contao?do=article&table=tl_content&id=5');
        $this->bag->set(BackendViewTeaserListener::SESSION_KEY, ['dismissed' => $dismissed, 'hiddenAt' => $hiddenAt]);
        $this->connection->method('fetchOne')->willReturn(1);
        $this->message->expects($shown ? self::once() : self::never())->method('__call');

        $this->listener($request)($this->dataContainer(5));
    }

    public function testHidesNoticeWithValidTokenAndRedirects(): void
    {
        $this->tokenManager->method('isTokenValid')->willReturn(true);
        $request = $this->request('/contao?do=article&id=5&bs_backend_view_teaser=hide&token=abc');

        try {
            $this->listener($request)($this->dataContainer(5));
            self::fail('Expected a redirect');
        } catch (RedirectResponseException $exception) {
            self::assertSame('/contao?do=article&id=5', $exception->getResponse()->headers->get('Location'));
        }

        $state = $this->bag->get(BackendViewTeaserListener::SESSION_KEY);
        self::assertIsArray($state);
        self::assertSame(1, $state['dismissed']);
        self::assertIsInt($state['hiddenAt']);
    }

    public function testCountsDismissals(): void
    {
        $this->tokenManager->method('isTokenValid')->willReturn(true);
        $request = $this->request('/contao?do=article&id=5&bs_backend_view_teaser=hide&token=abc');
        $this->bag->set(BackendViewTeaserListener::SESSION_KEY, ['dismissed' => 2, 'hiddenAt' => 0]);

        try {
            $this->listener($request)($this->dataContainer(5));
            self::fail('Expected a redirect');
        } catch (RedirectResponseException) {
        }

        $state = $this->bag->get(BackendViewTeaserListener::SESSION_KEY);
        self::assertIsArray($state);
        self::assertSame(3, $state['dismissed']);
    }

    public function testKeepsNoticeWithInvalidToken(): void
    {
        $this->tokenManager->method('isTokenValid')->willReturn(false);

        try {
            $this->listener($this->request('/contao?do=article&id=5&bs_backend_view_teaser=hide&token=bad'))(
                $this->dataContainer(5),
            );
            self::fail('Expected a redirect');
        } catch (RedirectResponseException) {
        }

        self::assertFalse($this->bag->has(BackendViewTeaserListener::SESSION_KEY));
    }

    private function listener(
        Request $request,
        bool $backendViewInstalled = false,
        Environment|null $twig = null,
        bool $listViewTemplate = false,
    ): BackendViewTeaserListener {
        $requestStack = new RequestStack();
        $requestStack->push($request);

        if ($twig === null) {
            $twig = $this->createMock(Environment::class);
            $twig->method('render')->willReturn('<teaser>');
        }

        $loader = $this->createMock(LoaderInterface::class);
        $loader->method('exists')->willReturn($listViewTemplate);
        $twig->method('getLoader')->willReturn($loader);

        $dca        = ['config' => ['ptable' => 'tl_article']];
        $dcaManager = $this->createMock(DcaManager::class);
        $dcaManager->method('getDefinition')->with('tl_content')->willReturn(new Definition('tl_content', $dca));

        $framework = $this->createMock(ContaoFramework::class);
        $framework->method('getAdapter')->willReturn($this->message);

        return new BackendViewTeaserListener(
            $requestStack,
            $this->connection,
            $dcaManager,
            $this->tokenManager,
            'contao_csrf_token',
            $twig,
            $framework,
            $this->teaser,
            $this->createMock(AssetsManager::class),
            $backendViewInstalled,
            self::REAPPEAR_AFTER,
        );
    }

    private function request(string $uri): Request
    {
        $session = new Session(new MockArraySessionStorage());
        $session->registerBag($this->bag);
        // Starting the session initializes the bag, so values have to be set afterwards.
        $session->start();

        $request = Request::create($uri);
        $request->setSession($session);

        return $request;
    }

    private function dataContainer(int $pid): DataContainer
    {
        $dataContainer = $this->createMock(DataContainer::class);
        $dataContainer->method('__get')->willReturnMap([['currentPid', $pid]]);

        return $dataContainer;
    }
}
