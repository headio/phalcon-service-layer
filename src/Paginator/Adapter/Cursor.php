<?php
/**
 * This source file is subject to the MIT License.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this package.
 */
declare(strict_types=1);

namespace Headio\Phalcon\ServiceLayer\Paginator\Adapter;

use Headio\Phalcon\ServiceLayer\Paginator\Cursor\QueryableInterface;
use Phalcon\Di\Injectable;
use Headio\Phalcon\ServiceLayer\Exception\InvalidArgumentException;
use Headio\Phalcon\ServiceLayer\Exception\RuntimeException;
use Phalcon\Mvc\Model\Resultset;
use Phalcon\Mvc\Model\ResultsetInterface;
use Phalcon\Mvc\View;
use Phalcon\Mvc\Router\RouteInterface;
use JsonSerializable;

use function array_reverse;
use function array_slice;
use function implode;
use function is_null;
use function json_encode;
use function sprintf;

/**
 * @property \Phalcon\Mvc\RouterInterface $router
 */
class Cursor extends Injectable implements CursorInterface, JsonSerializable
{
    private int $count;

    private array $items;

    private bool $pageable;

    private RouteInterface $route;

    private Resultset $resultset;

    /**
     * @throws InvalidArgumentException when the resultset isn't Phalcon's,
     *     which this paginator counts and indexes
     */
    public function __construct(
        ResultsetInterface $resultset,
        private int $itemsPerPage,
        private QueryableInterface $query
    ) {
        if (!$resultset instanceof Resultset) {
            throw new InvalidArgumentException(
                sprintf('The cursor paginator needs a %s, %s given.', Resultset::class, $resultset::class)
            );
        }

        $this->resultset = $resultset;
        $this->itemsPerPage = abs($itemsPerPage);
        $this->count = $resultset->count();
        $this->pageable = $this->count > $this->itemsPerPage;
        $this->route = $this->router->getMatchedRoute();
        $this->items = array_slice($resultset->toArray(), 0, $this->itemsPerPage, true);
    }

    /**
     * @inheritDoc
     */
    #[\Override]
    public function getItems(): array
    {
        if ($this->query->isBefore()) {
            return array_reverse($this->items, true);
        }

        return $this->items;
    }

    /**
     * @inheritDoc
     */
    #[\Override]
    public function renderLinks(?string $partial = null): string
    {
        $view = $this->view;

        if (!$view instanceof View) {
            throw new RuntimeException(
                sprintf('Rendering the cursor links needs a %s view, which renders partials.', View::class)
            );
        }

        return $view->getPartial(
            is_null($partial) ? 'partials/cursorPaginatorControls' : $partial,
            [
                'isFirst' => $this->isFirst(),
                'isRewound' => $this->isRewound(),
                'isPageable' => $this->pageable,
                'nextUrl' => $this->getNextUrl(),
                'prevUrl' => $this->getPrevUrl(),
            ]
        );
    }

    /**
     * @inheritDoc
     */
    #[\Override]
    public function getNextUrl(): ?string
    {
        if (is_null($cursor = $this->getNextCursor())) {
            return null;
        }

        /** @var \Phalcon\Support\Collection\CollectionInterface */
        $definition = $this->getDI()
            ->get('config')
            ->paginator
            ->cursor
            ->queryIdentifiers
        ;

        if ($this->isFirst()) {
            $route = implode('/', [
                $this->route->getPattern(),
                $definition->get('after'),
                $cursor,
            ]);

            return $this->url->get($route);
        }

        return $this->url->get(
            [
                'for' => $this->route->getName(),
                'cursor' => $cursor,
                'paging' => $definition->get('after'),
            ]
        );
    }

    /**
     * @inheritDoc
     */
    #[\Override]
    public function getPrevUrl(): ?string
    {
        if (is_null($cursor = $this->getPrevCursor())) {
            return null;
        }

        /** @var \Phalcon\Support\Collection\CollectionInterface */
        $definition = $this->getDI()
            ->get('config')
            ->paginator
            ->cursor
            ->queryIdentifiers
        ;

        return $this->url->get(
            [
                'for' => $this->route->getName(),
                'cursor' => $cursor,
                'paging' => $definition->get('before'),
            ]
        );
    }

    /**
     * @inheritDoc
     */
    #[\Override]
    public function getNextCursor(): ?int
    {
        if ($this->pageable) {
            if ($this->query->isBefore()) {
                return $this->query->getCursor();
            }

            // the last record of the page
            $this->resultset->seek($this->itemsPerPage - 1);

            return $this->resultset->current()->id;
        }

        return $this->isRewound() ? $this->resultset->getFirst()->id : null;
    }

    /**
     * @inheritDoc
     */
    #[\Override]
    public function getPrevCursor(): ?int
    {
        if (!$this->query->isPaging()) {
            return null;
        }

        if ($this->query->isAfter()) {
            return $this->query->getCursor();
        }

        return $this->resultset->getLast()->id;
    }

    /**
     * @inheritDoc
     */
    #[\Override]
    public function isFirst(): bool
    {
        return !$this->query->isBefore() && !$this->query->isAfter();
    }

    /**
     * @inheritDoc
     */
    #[\Override]
    public function isPageable(): bool
    {
        return $this->pageable;
    }

    /**
     * @inheritDoc
     */
    #[\Override]
    public function isRewound(): bool
    {
        return $this->query->isBefore() && !$this->pageable;
    }

    /**
     * @inheritDoc
     */
    #[\Override]
    public function toArray(): array
    {
        $items = $this->items;

        if ($this->query->isBefore()) {
            $items = array_reverse($items, true);
        }

        return [
            'items' => $items,
            'items_per_page' => $this->itemsPerPage,
            'next_url' => $this->getNextUrl(),
            'pageable' => $this->isPageable(),
            'prev_url' => $this->getPrevUrl(),
        ];
    }

    /**
     * @inheritDoc
     */
    #[\Override]
    public function jsonSerialize(): mixed
    {
        return $this->toArray();
    }

    /**
     * @inheritDoc
     */
    #[\Override]
    public function toJson(int $flags = 0): string|bool
    {
        $options = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | $flags;

        return json_encode($this->jsonSerialize(), $options);
    }
}
