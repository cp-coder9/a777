<?php

declare(strict_types=1);

namespace Architex\Http;

use Closure;
use JsonException;

final readonly class Response
{
    /** @param array<string,mixed> $payload @param array<string,string> $headers */
    private function __construct(
        private int $status,
        private array $payload,
        private array $headers,
        private bool $suppressBody,
        private ?string $rawBody = null,
    ) {}

    /** @param array<string,mixed> $meta */
    public static function success(mixed $data, array $meta = [], int $status = 200, array $headers = []): self
    {
        return self::make($status, ['data' => $data, 'meta' => $meta, 'error' => null], $headers);
    }

    /** @param array<string,mixed>|null $details @param array<string,string> $headers */
    public static function error(int $status, string $code, string $message, ?string $requestId = null, ?array $details = null, array $headers = []): self
    {
        $meta = $requestId === null ? [] : ['requestId' => $requestId];
        return self::make($status, ['data' => null, 'meta' => $meta, 'error' => ['code' => $code, 'message' => $message, 'details' => $details]], $headers);
    }

    /** @param array<string,string> $headers */
    public static function binary(string $body, string $contentType, array $headers = [], int $status = 200): self
    {
        if (preg_match('/\A[a-z0-9][a-z0-9!#$&^_.+\/-]{0,126}\z/i', $contentType) !== 1) {
            throw new \InvalidArgumentException('The response content type is invalid.');
        }
        $headers = self::normaliseHeaders(array_replace($headers, ['Content-Type' => $contentType]), false);
        return new self($status, ['data'=>null,'meta'=>[],'error'=>null], $headers, false, $body);
    }

    /** @param array<string,mixed> $meta */
    public function withMeta(array $meta): self
    {
        return self::make($this->status, [
            'data' => $this->payload['data'],
            'meta' => array_replace($this->payload['meta'], $meta),
            'error' => $this->payload['error'],
        ], $this->headers, $this->suppressBody, $this->rawBody);
    }

    /** Same response with its data replaced (used by the project-access list filter). */
    public function withData(mixed $data): self
    {
        return self::make($this->status, ['data' => $data, 'meta' => $this->payload['meta'], 'error' => $this->payload['error']], $this->headers, $this->suppressBody, $this->rawBody);
    }

    public function isJson(): bool
    {
        return $this->rawBody === null;
    }

    /** @return mixed */
    public function data(): mixed
    {
        return $this->payload['data'] ?? null;
    }

    public function withoutBody(): self
    {
        return new self($this->status, $this->payload, $this->headers, true, $this->rawBody);
    }

    /** @param array<string,string> $headers */
    public function withHeaders(array $headers): self
    {
        return self::make($this->status, $this->payload, array_replace($this->headers, $headers), $this->suppressBody, $this->rawBody);
    }

    public function status(): int
    {
        return $this->status;
    }

    public function header(string $name): ?string
    {
        foreach ($this->headers as $header => $value) {
            if (strcasecmp($header, $name) === 0) {
                return $value;
            }
        }

        return null;
    }

    /** @return array{data:mixed,meta:array<string,mixed>,error:array{code:string,message:string,details:array<string,mixed>|null}|null} */
    public function json(): array
    {
        return $this->payload;
    }

    public function body(): string
    {
        if ($this->suppressBody) {
            return '';
        }
        if ($this->rawBody !== null) {
            return $this->rawBody;
        }

        try {
            return json_encode($this->payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
        } catch (JsonException) {
            return json_encode(self::encodingFailurePayload($this->payload), JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
        }
    }

    /** @param Closure(int):void|null $statusEmitter @param Closure(string):void|null $headerEmitter @param Closure(string):void|null $bodyEmitter */
    public function emit(?Closure $statusEmitter = null, ?Closure $headerEmitter = null, ?Closure $bodyEmitter = null): void
    {
        $statusEmitter ??= static fn (int $status): int|bool => http_response_code($status);
        $headerEmitter ??= static function (string $header): void { header($header, true); };
        $bodyEmitter ??= static function (string $body): void { echo $body; };

        $statusEmitter($this->status);
        foreach ($this->headers as $name => $value) {
            $headerEmitter($name . ': ' . $value);
        }
        $body = $this->body();
        if ($body !== '') {
            $bodyEmitter($body);
        }
    }

    /** @param array<string,mixed> $payload @param array<string,string> $headers */
    private static function make(int $status, array $payload, array $headers = [], bool $suppressBody = false, ?string $rawBody = null): self
    {
        $headers = self::normaliseHeaders($headers, $rawBody === null);
        try {
            json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
            return new self($status, $payload, $headers, $suppressBody, $rawBody);
        } catch (JsonException) {
            return new self(500, self::encodingFailurePayload($payload), $headers, $suppressBody, null);
        }
    }

    /** @param array<string,mixed> $payload @return array{data:null,meta:array<string,mixed>,error:array{code:string,message:string,details:null}} */
    private static function encodingFailurePayload(array $payload): array
    {
        $requestId = $payload['meta']['requestId'] ?? null;
        return [
            'data' => null,
            'meta' => is_string($requestId) ? ['requestId' => $requestId] : [],
            'error' => ['code' => 'internal_error', 'message' => 'The response could not be encoded.', 'details' => null],
        ];
    }

    /** @param array<string,string> $headers @return array<string,string> */
    private static function normaliseHeaders(array $headers, bool $forceJson = true): array
    {
        $normalised = [];
        foreach ($headers as $name => $value) {
            $normalised[strtolower($name)] = [self::canonicalHeaderName($name), $value];
        }
        if ($forceJson) {
            unset($normalised['content-type']);
        }

        $result = $forceJson ? ['Content-Type' => 'application/json; charset=utf-8'] : [];
        foreach ($normalised as [$name, $value]) {
            $result[$name] = $value;
        }

        return $result;
    }

    private static function canonicalHeaderName(string $name): string
    {
        return implode('-', array_map(static fn (string $part): string => ucfirst(strtolower($part)), explode('-', $name)));
    }
}
