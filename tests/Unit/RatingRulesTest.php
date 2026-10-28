<?php

declare(strict_types=1);

namespace OndeVai\Tests\Unit;

use OndeVai\Services\RatingRules;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Mutual rating (US-25). Request: Fernanda (1) is the requester, Inês (2) the helper. */
final class RatingRulesTest extends TestCase
{
    private const CLOSED = ['status' => 'closed', 'requester_id' => 1, 'helper_id' => 2];

    private RatingRules $rules;

    protected function setUp(): void
    {
        $this->rules = new RatingRules();
    }

    private function rate(int $raterId, array $request = self::CLOSED, bool $alreadyRated = false, string $stars = '5', string $comment = ''): array
    {
        return $this->rules->validate($request, $raterId, $alreadyRated, ['stars' => $stars, 'comment' => $comment]);
    }

    public function testRequesterRatesTheHelper(): void
    {
        $this->assertSame(['errors' => [], 'toUserId' => 2, 'stars' => 5, 'comment' => null], $this->rate(1));
    }

    public function testHelperRatesTheRequesterWithAComment(): void
    {
        $result = $this->rate(2, stars: '4', comment: '  Very friendly  ');

        $this->assertSame(1, $result['toUserId']);
        $this->assertSame(4, $result['stars']);
        $this->assertSame('Very friendly', $result['comment']);
    }

    public function testSomeoneElseCannotRate(): void
    {
        $this->assertArrayHasKey('rating', $this->rate(3)['errors']);
    }

    public function testYouCannotRateYourself(): void
    {
        // Only possible with broken data: the same person on both sides
        $request = ['status' => 'closed', 'requester_id' => 1, 'helper_id' => 1];

        $this->assertSame('You cannot rate yourself.', $this->rate(1, $request)['errors']['rating']);
    }

    public function testYouCannotRateTwice(): void
    {
        $this->assertSame('You have already rated this request.', $this->rate(1, alreadyRated: true)['errors']['rating']);
    }

    public function testYouCannotRateARequestThatIsNotClosed(): void
    {
        foreach (['accepted', 'bought', 'delivered'] as $status) {
            $request = ['status' => $status] + self::CLOSED;
            $this->assertSame('You can rate once the request is closed.', $this->rate(1, $request)['errors']['rating'], $status);
        }
    }

    public function testNobodyCanRateARequestWithoutHelper(): void
    {
        $this->assertArrayHasKey('rating', $this->rate(1, ['status' => 'expired', 'requester_id' => 1, 'helper_id' => null])['errors']);
    }

    #[DataProvider('invalidStars')]
    public function testStarsMustBeAWholeNumberFrom1To5(string $stars): void
    {
        $this->assertSame(['stars'], array_keys($this->rate(1, stars: $stars)['errors']));
    }

    /** @return array<string, array{string}> */
    public static function invalidStars(): array
    {
        return ['empty' => [''], 'zero' => ['0'], 'six' => ['6'], 'decimal' => ['4.5'], 'text' => ['five']];
    }

    public function testCommentOfAtMost500Characters(): void
    {
        $this->assertSame([], $this->rate(1, comment: str_repeat('a', 500))['errors']);
        $this->assertSame(['comment'], array_keys($this->rate(1, comment: str_repeat('a', 501))['errors']));
    }
}
