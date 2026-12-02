<?php
declare(strict_types=1);

namespace App\UI\List;

/** Construye URLs CoreList conservando solo el estado declarado por el contrato. */
final class CoreListUrlBuilder
{
    public function __construct(
        private readonly ListDefinition $definition,
        private readonly ListState $state
    ) {
        $definition->assertState($state);
    }

    /** @param array<string, scalar|list<scalar>|null> $overrides */
    public function endpoint(array $overrides = [], bool $reset = false): string
    {
        return $this->build($this->definition->navigation->endpoint, $overrides, $reset);
    }

    /** @param array<string, scalar|list<scalar>|null> $overrides */
    public function pushUrl(array $overrides = [], bool $reset = false): string
    {
        return $this->build($this->definition->navigation->pushUrl, $overrides, $reset);
    }

    public function formAction(bool $canonical = true): string
    {
        $url = $canonical ? $this->definition->navigation->pushUrl : $this->definition->navigation->endpoint;
        $parts = parse_url($url);
        if ($parts === false) {
            return $url;
        }
        unset($parts['fragment']);

        return $this->assemble($parts, []);
    }

    /** @return array<string, scalar|list<scalar>> */
    public function baseParameters(bool $canonical = true): array
    {
        $url = $canonical ? $this->definition->navigation->pushUrl : $this->definition->navigation->endpoint;
        $parts = parse_url($url);
        $query = [];
        if ($parts !== false) {
            parse_str((string) ($parts['query'] ?? ''), $query);
        }

        return $query;
    }

    /** @param list<string> $excluded @return array<string, scalar|list<scalar>> */
    public function stateParameters(array $excluded = []): array
    {
        $excludedMap = array_fill_keys($excluded, true);
        return array_filter(
            $this->managedParameters(),
            static fn(mixed $value, string $key): bool => !isset($excludedMap[$key]) && self::hasValue($value),
            ARRAY_FILTER_USE_BOTH
        );
    }

    /** @param array<string, scalar|list<scalar>|null> $overrides */
    private function build(string $baseUrl, array $overrides, bool $reset): string
    {
        $parts = parse_url($baseUrl);
        if ($parts === false) {
            return $baseUrl;
        }

        $query = [];
        parse_str((string) ($parts['query'] ?? ''), $query);
        if (!$reset) {
            $query = array_replace($query, $this->managedParameters());
        }
        foreach ($overrides as $key => $value) {
            if ($value === null || !self::hasValue($value)) {
                unset($query[$key]);
                continue;
            }
            $query[$key] = $value;
        }
        foreach ($query as $key => $value) {
            if (!self::hasValue($value)) {
                unset($query[$key]);
            }
        }

        return $this->assemble($parts, $query);
    }

    /** @param array<string, mixed> $parts @param array<string, mixed> $query */
    private function assemble(array $parts, array $query): string
    {
        $url = '';
        if (isset($parts['scheme'])) {
            $url .= $parts['scheme'] . '://';
        }
        if (isset($parts['user'])) {
            $url .= $parts['user'];
            if (isset($parts['pass'])) {
                $url .= ':' . $parts['pass'];
            }
            $url .= '@';
        }
        $url .= $parts['host'] ?? '';
        if (isset($parts['port'])) {
            $url .= ':' . $parts['port'];
        }
        $url .= $parts['path'] ?? '';
        if ($query !== []) {
            $url .= '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986);
        }
        if (isset($parts['fragment'])) {
            $url .= '#' . $parts['fragment'];
        }

        return $url;
    }

    /** @return array<string, scalar|list<scalar>> */
    private function managedParameters(): array
    {
        $parameters = [];
        if ($this->definition->search->enabled && trim($this->state->search) !== '') {
            $parameters[$this->definition->search->parameter] = $this->state->search;
        }
        foreach ($this->state->filters as $id => $value) {
            if (self::hasValue($value)) {
                $parameters[$id] = $value;
            }
        }
        if ($this->definition->sort->enabled && $this->state->sort !== '') {
            $parameters[$this->definition->sort->parameter] = $this->state->sort;
        }
        if ($this->definition->pagination->enabled) {
            $parameters[$this->definition->pagination->perPageParameter] = $this->state->perPage;
            if ($this->definition->pagination->strategy === 'page') {
                $parameters[$this->definition->pagination->pageParameter] = $this->state->page;
            } elseif ($this->state->cursor !== '') {
                $parameters[$this->definition->pagination->cursorParameter] = $this->state->cursor;
                $parameters[$this->definition->pagination->cursorDirectionParameter] = $this->state->cursorDirection;
            }
        }

        return $parameters;
    }

    private static function hasValue(mixed $value): bool
    {
        if (is_array($value)) {
            return $value !== [];
        }
        return $value !== null && $value !== '';
    }
}
