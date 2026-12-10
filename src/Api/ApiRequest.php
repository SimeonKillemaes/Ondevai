<?php

declare(strict_types=1);

namespace OndeVai\Api;

use Closure;

/**
 * Everything an API handler gets about one call. The partner key has already been checked;
 * the acting user has been looked up, but no rule has been applied to it yet.
 */
final class ApiRequest
{
    /** @var array<string, mixed>|null */
    private ?array $parsedBody = null;

    /**
     * @param array<string, string> $query
     * @param Closure(): string $readBody reads the raw body (only when a handler asks for it)
     */
    public function __construct(
        public readonly string $method,
        public readonly string $path,
        public readonly array $query,
        public readonly string $keyLabel,
        public readonly ActingUser $actingUser,
        private readonly ?string $contentType,
        private readonly Closure $readBody,
    ) {
    }

    /**
     * The JSON body as an array; 400 invalid_body when it is not a valid JSON object.
     *
     * @return array<string, mixed>
     * @throws ApiException
     */
    public function body(): array
    {
        return $this->parsedBody ??= JsonBody::parse(($this->readBody)(), $this->contentType);
    }

    /**
     * For endpoints that need X-Acting-User: 400 invalid_body when the header is missing
     * (contract, section 1). Whether the user may act is still up to the endpoint.
     *
     * @throws ApiException
     */
    public function requireActingUserHeader(): ActingUser
    {
        if ($this->actingUser->givenEmail === null) {
            throw new ApiException(ApiError::InvalidBody, 'The X-Acting-User header is missing.');
        }

        return $this->actingUser;
    }
}
