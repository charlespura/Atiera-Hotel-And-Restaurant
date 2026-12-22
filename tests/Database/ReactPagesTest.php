<?php

namespace Tests\Database;

use App\Models\User;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Inertia\Inertia;
use Tests\TestCase;

/**
 * Opens every React page that needs no address parameter, as demo.admin and demo.employee, the way the browser's
 * Inertia client does (X-Inertia), and checks that each answers. With REACT_PAGE_DUMP=<folder> it also saves each
 * page object there, so tests/react/pages.test.tsx can render the real page with the real props: a crash while
 * rendering (like a Tooltip outside its provider) shows up there, which these PHP tests cannot see.
 */
final class ReactPagesTest extends TestCase
{
    /** GET addresses that end the session or start a download, which a page sweep must not open. */
    private const SKIP = ['logout', 'download', 'export', 'redirect', 'not-me', 'verify-email', 'file.php', 'photo.php', 'stream', 'schedulereport', 'attendance-report', 'chatbot.php'];

    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('ATIERA_MARIADB_TEST') !== '1') {
            $this->markTestSkipped('Enable ATIERA_MARIADB_TEST for a seeded disposable MariaDB database.');
        }
        config(['database.connections.mysql.database' => 'atiera_db_test']);
        DB::setDefaultConnection('mysql');
        DB::beginTransaction();
        $this->beforeApplicationDestroyed(fn () => DB::rollBack());
        Mail::fake();
    }

    public function test_every_react_page_answers_for_an_admin_and_an_employee(): void
    {
        $dump = getenv('REACT_PAGE_DUMP') ?: null;
        if ($dump !== null && ! is_dir($dump)) {
            mkdir($dump, 0777, true);
        }
        $pages = 0;
        $failed = [];
        foreach (['demo.admin', 'demo.employee'] as $username) {
            $user = User::where('username', $username)->firstOrFail();
            foreach ($this->addresses() as $uri) {
                $response = $this->actingAs($user)->get('/'.ltrim($uri, '/'), [
                    'X-Inertia' => 'true',
                    'X-Inertia-Version' => (string) Inertia::getVersion(),
                    'X-Requested-With' => 'XMLHttpRequest',
                ]);
                // A crash has no X-Inertia header, so check it before skipping non-React pages. (503 is a deliberate
                // "not configured" answer, e.g. Discord sign-in without its keys.)
                if ($response->getStatusCode() === 500) {
                    $failed[] = "$username $uri: HTTP {$response->getStatusCode()} ".substr((string) $response->exception?->getMessage(), 0, 160);

                    continue;
                }
                if ($response->headers->get('X-Inertia') !== 'true') {
                    continue;
                }
                // A page this person may not open answers with the error page; one of each kind is drawn too.
                if (in_array($response->getStatusCode(), [403, 404, 503], true) && $response->json('component') === 'shared/error') {
                    if ($dump !== null) {
                        file_put_contents("$dump/$username--error-{$response->getStatusCode()}.json", $response->getContent());
                    }

                    continue;
                }
                if ($response->getStatusCode() !== 200) {
                    $failed[] = "$username $uri: HTTP {$response->getStatusCode()}";

                    continue;
                }
                $page = $response->json();
                $pages++;
                if ($dump !== null) {
                    $name = $username.'--'.trim(preg_replace('/[^a-z0-9]+/i', '-', $uri), '-').'.json';
                    file_put_contents($dump.'/'.$name, json_encode($page, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES));
                }
            }
        }

        $this->assertSame([], $failed);
        $this->assertGreaterThan(50, $pages, 'Fewer React pages answered than expected.');
    }

    /** @return list<string> */
    private function addresses(): array
    {
        $uris = [];
        foreach (app('router')->getRoutes() as $route) {
            /** @var Route $route */
            if (! in_array('GET', $route->methods(), true) || str_contains(preg_replace('/\{[^}]+\?\}/', '', $route->uri()), '{')) {
                continue;
            }
            $uri = preg_replace('#/?\{[^}]+\?\}#', '', $route->uri());
            foreach (self::SKIP as $word) {
                if (str_contains($uri, $word)) {
                    continue 2;
                }
            }
            $uris[$uri === '' ? '/' : $uri] = true;
        }
        ksort($uris);

        return array_keys($uris);
    }
}
