<?php

declare(strict_types=1);

namespace OndeVai\Tests\Http;

/**
 * Friendly error pages, and no technical details for visitors in production.
 * Two extra servers use a database address where nothing answers (port 1 on this computer):
 * one with APP_ENV=production (what Render runs) and, for comparison, one with APP_ENV=local,
 * which shows the raw error on purpose. That comparison proves the checks can see a leak.
 */
final class ErrorHandlingTest extends HttpTestCase
{
    private const UNREACHABLE_DATABASE = 'postgresql://nobody:nothing@127.0.0.1:1/nowhere';

    /** Text that would give away how the app is built or where its database is. */
    private const LEAKS = ['PDOException', 'SQLSTATE', 'Stack trace', 'Warning:', 'Fatal error', '.php', 'nobody', '127.0.0.1'];

    private static function brokenServer(int $port, string $appEnv): HttpClient
    {
        return new HttpClient(TestServer::start($port, [
            'DATABASE_URL' => self::UNREACHABLE_DATABASE,
            'APP_ENV' => $appEnv,
            'GEOCODER' => 'fake',
        ]));
    }

    private function assertNoLeaks(HttpResponse $response, string $what): void
    {
        foreach (self::LEAKS as $leak) {
            $this->assertStringNotContainsString($leak, $response->body, "$what shows \"$leak\"");
        }
    }

    // --- normal server ---

    public function testUnknownPageGivesTheFriendly404Page(): void
    {
        $response = $this->guest()->get('/this-page-does-not-exist');

        $this->assertSame(404, $response->status);
        $this->assertStringContainsString('We can&apos;t find this page', $response->body, 'a title per error since step 10');
        $this->assertStringContainsString('This page does not exist.', $response->body);
        $this->assertStringContainsString('Back to the home page', $response->body);
        $this->assertStringContainsString('class="site-header"', $response->body, 'inside the normal layout');
    }

    public function testWrongMethodGivesAFriendly405Page(): void
    {
        $response = $this->guest()->get('/logout');

        $this->assertSame(405, $response->status);
        $this->assertSame('POST', $response->header('Allow'));
        $this->assertStringContainsString('This action is not allowed on this page.', $response->body);
    }

    // --- production, database down ---

    public function testDatabaseDownGivesAClearMessageWithoutTechnicalDetails(): void
    {
        $client = self::brokenServer(8011, 'production');

        foreach (['/login', '/register', '/dashboard', '/groups/1'] as $url) {
            $response = $client->get($url);

            $this->assertSame(503, $response->status, $url);
            $this->assertSame('60', $response->header('Retry-After'), $url);
            $this->assertStringContainsString("OndeVai can't reach its database right now. Please try again in a minute.", html_entity_decode($response->body, ENT_QUOTES | ENT_HTML5), $url);
            $this->assertNoLeaks($response, $url);
        }
    }

    public function testPostWithDatabaseDownAlsoGivesTheClearMessage(): void
    {
        $client = self::brokenServer(8011, 'production');

        // no page could be loaded to get a token; the database is needed before the token is checked
        $response = $client->post('/login', ['email' => 'fernanda@example.com', 'password' => 'ondevai'], withToken: false);

        $this->assertSame(503, $response->status);
        $this->assertNoLeaks($response, 'POST /login');
    }

    public function testPagesWithoutTheDatabaseStillWork(): void
    {
        $response = self::brokenServer(8011, 'production')->get('/');

        $this->assertSame(200, $response->status);
        $this->assertStringContainsString('OndeVai', $response->body);
    }

    public function testHealthCheckReportsTheDatabaseAsDown(): void
    {
        $response = self::brokenServer(8011, 'production')->get('/health');

        $this->assertSame(503, $response->status);
        $this->assertSame(['status' => 'error', 'database' => 'error'], json_decode($response->body, true));
    }

    public function testProductionSessionCookieIsSecureHttpOnlyAndSameSite(): void
    {
        $response = self::brokenServer(8011, 'production')->get('/');

        $cookie = implode("\n", $response->setCookieLines());
        $this->assertStringContainsString('ondevai_session=', $cookie);
        $this->assertStringContainsStringIgnoringCase('secure', $cookie);
        $this->assertStringContainsStringIgnoringCase('HttpOnly', $cookie);
        $this->assertStringContainsStringIgnoringCase('SameSite=Lax', $cookie);
    }

    public function testForComparisonTheLocalDeveloperSetupDoesShowTheRawError(): void
    {
        // APP_ENV=local shows PHP errors on purpose (for the developer). If this test failed,
        // the leak checks above could not see a leak and would prove nothing.
        $response = self::brokenServer(8012, 'local')->get('/login');

        $this->assertStringContainsString('PDOException', $response->body);
    }
}
