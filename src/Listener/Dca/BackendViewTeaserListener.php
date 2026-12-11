<?php

declare(strict_types=1);

namespace ContaoBootstrap\Grid\Listener\Dca;

use Contao\CoreBundle\Csrf\ContaoCsrfTokenManager;
use Contao\CoreBundle\DependencyInjection\Attribute\AsCallback;
use Contao\CoreBundle\Exception\RedirectResponseException;
use Contao\CoreBundle\Framework\ContaoFramework;
use Contao\DataContainer;
use Contao\Message;
use ContaoBootstrap\Grid\View\BackendViewTeaser;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Netzmacht\Contao\Toolkit\Dca\DcaManager;
use Netzmacht\Contao\Toolkit\View\Assets\AssetsManager;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Attribute\AttributeBagInterface;
use Symfony\Component\Security\Csrf\CsrfToken;
use Twig\Environment;

use function http_build_query;
use function is_array;
use function is_int;
use function is_string;
use function time;

/**
 * Shows a dismissible notice about the backend view extension in content lists which contain a grid.
 *
 * Since Contao 5.7 the notice is placed between the global operations and the listing by extending the list view
 * template. Older versions show it as message above the list.
 *
 * The notice is only shown if the backend view extension is not installed. Dismissals are stored in the Contao
 * backend session, which Contao keeps per user across logins. After each dismissal the notice reappears after the
 * configured interval of that dismissal. Once all intervals are used up, a dismissal hides it for good.
 */
final class BackendViewTeaserListener
{
    public const QUERY_PARAMETER = 'bs_backend_view_teaser';

    public const SESSION_KEY = 'bs_backend_view_teaser';

    private const GRID_TYPES = ['bs_grid_wrapper', 'bs_gridStart'];

    /** The list view template of Contao 5.7+. Older versions render the list view without Twig. */
    private const LIST_VIEW_TEMPLATE = '@Contao_ContaoCoreBundle/backend/data_container/table/view/parent.html.twig';

    /**
     * @param bool      $backendViewInstalled Whether the backend view extension is installed.
     * @param list<int> $reappearAfter        Seconds after which the notice is shown again, one entry per dismissal.
     *                                        A dismissal without an entry hides the notice for good.
     */
    public function __construct(
        private readonly RequestStack $requestStack,
        private readonly Connection $connection,
        private readonly DcaManager $dcaManager,
        private readonly ContaoCsrfTokenManager $tokenManager,
        private readonly string $tokenName,
        private readonly Environment $twig,
        private readonly ContaoFramework $framework,
        private readonly BackendViewTeaser $teaser,
        private readonly AssetsManager $assetsManager,
        private readonly bool $backendViewInstalled,
        private readonly array $reappearAfter,
    ) {
    }

    /** Runs late, so the notice follows other messages added by onload callbacks in Contao < 5.7. */
    #[AsCallback('tl_content', 'config.onload', priority: -100)]
    public function __invoke(DataContainer|null $dataContainer = null): void
    {
        $request = $this->requestStack->getCurrentRequest();
        if ($this->backendViewInstalled || $request === null || $request->query->has('act')) {
            return;
        }

        if ($request->query->get(self::QUERY_PARAMETER) === 'hide') {
            $this->hide($request);
        }

        if ($this->isHidden($request)) {
            return;
        }

        $pid = $dataContainer?->currentPid ?? 0;
        // DC_Table resolves the (dynamic) parent table and writes it to the DCA before the onload callbacks run.
        $ptable = $this->dcaManager->getDefinition('tl_content')->get(['config', 'ptable']);
        if ($pid < 1 || ! is_string($ptable) || ! $this->containsGrid($pid, $ptable)) {
            return;
        }

        $this->assetsManager->addStylesheet('contao_bootstrap_grid::css/backend-view-teaser.css');
        $html = $this->twig->render(
            '@Contao/backend/backend_view_teaser.html.twig',
            ['hide_url' => $this->hideUrl($request)],
        );

        // The list view template shows the notice below the global operations. Without it, it becomes a message.
        if ($this->twig->getLoader()->exists(self::LIST_VIEW_TEMPLATE)) {
            $this->teaser->show($html);

            return;
        }

        $this->framework->getAdapter(Message::class)->addRaw($html);
    }

    private function hide(Request $request): void
    {
        $token = $request->query->get('token');
        if (is_string($token) && $this->tokenManager->isTokenValid(new CsrfToken($this->tokenName, $token))) {
            $this->sessionBag($request)?->set(
                self::SESSION_KEY,
                ['dismissed' => $this->dismissals($request) + 1, 'hiddenAt' => time()],
            );
        }

        $query = $request->query->all();
        unset($query[self::QUERY_PARAMETER], $query['token']);

        throw new RedirectResponseException($this->url($request, $query));
    }

    private function isHidden(Request $request): bool
    {
        $state = $this->state($request);
        if ($state === null) {
            return false;
        }

        $interval = $this->reappearAfter[$state['dismissed'] - 1] ?? null;

        return $interval === null || $state['hiddenAt'] + $interval > time();
    }

    private function dismissals(Request $request): int
    {
        return $this->state($request)['dismissed'] ?? 0;
    }

    /** @return array{dismissed: positive-int, hiddenAt: int}|null */
    private function state(Request $request): array|null
    {
        $state = $this->sessionBag($request)?->get(self::SESSION_KEY);
        if (! is_array($state)) {
            return null;
        }

        $dismissed = $state['dismissed'] ?? null;
        $hiddenAt  = $state['hiddenAt'] ?? null;
        if (! is_int($dismissed) || $dismissed < 1 || ! is_int($hiddenAt)) {
            return null;
        }

        return ['dismissed' => $dismissed, 'hiddenAt' => $hiddenAt];
    }

    private function containsGrid(int $pid, string $ptable): bool
    {
        $count = $this->connection->fetchOne(
            'SELECT COUNT(*) FROM tl_content WHERE pid = :pid AND ptable = :ptable AND type IN (:types)',
            ['pid' => $pid, 'ptable' => $ptable, 'types' => self::GRID_TYPES],
            ['types' => ArrayParameterType::STRING],
        );

        return (int) $count > 0;
    }

    private function hideUrl(Request $request): string
    {
        $query                        = $request->query->all();
        $query[self::QUERY_PARAMETER] = 'hide';
        $query['token']               = $this->tokenManager->getDefaultTokenValue();

        return $this->url($request, $query);
    }

    /** @param array<string, mixed> $query */
    private function url(Request $request, array $query): string
    {
        $url = $request->getBaseUrl() . $request->getPathInfo();

        return $query === [] ? $url : $url . '?' . http_build_query($query);
    }

    private function sessionBag(Request $request): AttributeBagInterface|null
    {
        if (! $request->hasSession()) {
            return null;
        }

        $bag = $request->getSession()->getBag('contao_backend');

        return $bag instanceof AttributeBagInterface ? $bag : null;
    }
}
