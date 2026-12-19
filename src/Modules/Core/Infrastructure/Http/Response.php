<?php

declare(strict_types = 1);

namespace Modules\Core\Infrastructure\Http;

/**
 * HTTP Response.
 */
class Response
{
    /** @var array<string, string> */
    private array $headers = [];

    /**
     * Cookies travel beside the named headers because HTTP allows several
     * Set-Cookie rows on one response. They are never emitted by PHP itself.
     *
     * @var list<array{name: string, value: string, options: array{expires?: int, path?: string, domain?: string, secure?: bool, httponly?: bool, samesite?: string}}>
     */
    private array $cookies = [];

    public function __construct(
        private string $content = '',
        private readonly int $statusCode = 200,
    ) {
    }

    public static function html(string $content, int $statusCode = 200): self
    {
        $response = new self($content, $statusCode);
        $response->setHeader('Content-Type', 'text/html; charset=UTF-8');

        return $response;
    }

    public static function json(mixed $data, int $statusCode = 200): JsonResponse
    {
        return JsonResponse::from($data, $statusCode);
    }

    /**
     * XML response with an explicit Content-Type (e.g. RSS/Atom feeds).
     */
    public static function xml(string $content, string $contentType = 'application/xml; charset=UTF-8'): self
    {
        $response = new self($content, 200);
        $response->setHeader('Content-Type', $contentType);

        return $response;
    }

    public static function redirect(string $url, int $statusCode = 302): self
    {
        $response = new self('', $statusCode);
        $response->setHeader('Location', $url);

        return $response;
    }

    public function getContent(): string
    {
        return $this->content;
    }

    public function setContent(string $content): void
    {
        $this->content = $content;
    }

    public function getStatusCode(): int
    {
        return $this->statusCode;
    }
    public function setHeader(string $name, string $value): void
    {
        $this->headers[$name] = $value;
    }

    public function getHeader(string $name): ?string
    {
        return $this->headers[$name] ?? null;
    }

    /** @return array<string, string> */
    public function getHeaders(): array
    {
        return $this->headers;
    }

    /**
     * Attach one cookie to this response. A second call with the same name
     * replaces the earlier one.
     *
     * @param array{expires?: int, path?: string, domain?: string, secure?: bool, httponly?: bool, samesite?: string} $options
     */
    public function setCookie(string $name, string $value, array $options = []): void
    {
        $this->cookies = array_values(array_filter(
            $this->cookies,
            static fn (array $cookie): bool => $cookie['name'] !== $name,
        ));
        $this->cookies[] = [
            'name'    => $name,
            'value'   => $value,
            'options' => $options,
        ];
    }

    /**
     * @return list<array{name: string, value: string, options: array{expires?: int, path?: string, domain?: string, secure?: bool, httponly?: bool, samesite?: string}}>
     */
    public function getCookies(): array
    {
        return $this->cookies;
    }

    /**
     * @return array{name: string, value: string, options: array{expires?: int, path?: string, domain?: string, secure?: bool, httponly?: bool, samesite?: string}}|null
     */
    public function getCookie(string $name): ?array
    {
        foreach ($this->cookies as $cookie) {
            if ($cookie['name'] === $name) {
                return $cookie;
            }
        }

        return null;
    }

    public function isRedirect(): bool
    {
        return in_array($this->statusCode, [301, 302, 303, 307, 308], true);
    }

    public function send(): void
    {
        http_response_code($this->statusCode);

        foreach ($this->headers as $name => $value) {
            header($name . ': ' . $value, true);
        }

        foreach ($this->cookies as $cookie) {
            header('Set-Cookie: ' . self::formatCookie($cookie), false);
        }

        echo $this->content;
    }

    /**
     * @param array{name: string, value: string, options: array{expires?: int, path?: string, domain?: string, secure?: bool, httponly?: bool, samesite?: string}} $cookie
     */
    private static function formatCookie(array $cookie): string
    {
        $options = $cookie['options'];
        $parts = [$cookie['name'] . '=' . rawurlencode($cookie['value'])];

        if (isset($options['expires'])) {
            $parts[] = 'Expires=' . gmdate('D, d M Y H:i:s', $options['expires']) . ' GMT';
        }

        if (isset($options['path'])) {
            $parts[] = 'Path=' . $options['path'];
        }

        if (isset($options['domain']) && '' !== $options['domain']) {
            $parts[] = 'Domain=' . $options['domain'];
        }

        if (true === ($options['secure'] ?? false)) {
            $parts[] = 'Secure';
        }

        if (true === ($options['httponly'] ?? false)) {
            $parts[] = 'HttpOnly';
        }

        if (isset($options['samesite']) && '' !== $options['samesite']) {
            $parts[] = 'SameSite=' . $options['samesite'];
        }

        return implode('; ', $parts);
    }
}
