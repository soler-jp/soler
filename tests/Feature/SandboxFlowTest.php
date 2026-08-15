<?php

namespace Tests\Feature;

use App\Models\SandboxSession;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class SandboxFlowTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function sandboxトップ画面に発行カードが表示される(): void
    {
        $response = $this->get(route('sandbox.index'));

        $response->assertOk();
        $response->assertSee(__('sandbox.headline'));
        $response->assertSee(__('sandbox.seeds.pre_init.name'));
        $response->assertSee(__('sandbox.seeds.initialized.name'));
        $response->assertSee(__('sandbox.cta'));
        $response->assertSee(__('sandbox.notice.line_1'));
        $response->assertDontSee('pre-alpha');
    }

    #[Test]
    public function sandboxを発行して入室すると認証され初期セットアップへ遷移する(): void
    {
        $issueResponse = $this
            ->withServerVariables(['REMOTE_ADDR' => '203.0.113.10'])
            ->post(route('sandbox.issue'), [
                'seed_type' => 'pre_init',
            ]);

        $sandboxSession = SandboxSession::query()->with('user')->sole();

        $issueResponse->assertRedirect(route('sandbox.enter', ['token' => $sandboxSession->token]));
        $this->assertNotNull($sandboxSession->user->selectedBusinessUnit);
        $this->assertNull($sandboxSession->user->selectedBusinessUnit?->currentFiscalYear);

        $enterResponse = $this->get(route('sandbox.enter', ['token' => $sandboxSession->token]));

        $enterResponse->assertRedirect(route('initialize'));
        $this->assertAuthenticatedAs($sandboxSession->user);
        $this->assertSame($sandboxSession->token, session(SandboxSession::SESSION_TOKEN_KEY));

        $initializeResponse = $this->get(route('initialize'));

        $initializeResponse->assertOk();
        $initializeResponse->assertSee('残り 3h 0m');
        $initializeResponse->assertSee(__('sandbox.banner.notice'));
    }

    #[Test]
    public function 初期セットアップなしsandboxを発行して入室するとダッシュボードへ遷移する(): void
    {
        $issueResponse = $this
            ->withServerVariables(['REMOTE_ADDR' => '203.0.113.11'])
            ->post(route('sandbox.issue'), [
                'seed_type' => 'initialized',
            ]);

        $sandboxSession = SandboxSession::query()->with('user.selectedBusinessUnit.currentFiscalYear')->sole();

        $issueResponse->assertRedirect(route('sandbox.enter', ['token' => $sandboxSession->token]));
        $this->assertNotNull($sandboxSession->user->selectedBusinessUnit);
        $this->assertNotNull($sandboxSession->user->selectedBusinessUnit?->currentFiscalYear);
        $this->assertSame((int) now()->year, $sandboxSession->user->selectedBusinessUnit?->currentFiscalYear?->year);

        $enterResponse = $this->get(route('sandbox.enter', ['token' => $sandboxSession->token]));

        $enterResponse->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($sandboxSession->user);
        $this->assertSame($sandboxSession->token, session(SandboxSession::SESSION_TOKEN_KEY));

        $dashboardResponse = $this->get(route('dashboard'));

        $dashboardResponse->assertOk();
        $dashboardResponse->assertSee(__('sandbox.banner.notice'));
        $dashboardResponse->assertSeeText($this->sandboxRemainingTimeLabel($sandboxSession->expires_at));
    }

    #[Test]
    public function 期限切れのsandboxセッションでは認証ルートにアクセスできない(): void
    {
        $user = User::factory()->create();
        $user->createBusinessUnitWithDefaults(['name' => 'Sandbox 事業']);

        $sandboxSession = SandboxSession::query()->create([
            'token' => str_repeat('a', 64),
            'user_id' => $user->id,
            'seed_type' => 'pre_init',
            'issued_ip' => '203.0.113.15',
            'expires_at' => now()->subMinute(),
        ]);

        $response = $this
            ->actingAs($user)
            ->withSession([SandboxSession::SESSION_TOKEN_KEY => $sandboxSession->token])
            ->get(route('initialize'));

        $response->assertRedirect(route('sandbox.expired'));
        $this->assertGuest();
    }

    #[Test]
    public function 同一ipからの同時発行上限を超えると発行を拒否する(): void
    {
        // このテストは per-IP 上限に到達したときの挙動だけを見たいので、
        // グローバル上限に先に当たらないよう config を上書きする。
        config([
            'sandbox.limits.active_sessions' => 10,
            'sandbox.limits.active_sessions_per_ip' => 1,
            'sandbox.limits.daily_issues' => 10,
            'sandbox.limits.issues_per_ip_per_day' => 10,
        ]);

        $user = User::factory()->create();
        SandboxSession::query()->create([
            'token' => str_repeat('b', 64),
            'user_id' => $user->id,
            'seed_type' => 'pre_init',
            'issued_ip' => '203.0.113.20',
            'expires_at' => now()->addHour(),
        ]);

        $response = $this
            ->from(route('sandbox.index'))
            ->withServerVariables(['REMOTE_ADDR' => '203.0.113.20'])
            ->post(route('sandbox.issue'), [
                'seed_type' => 'pre_init',
            ]);

        $response->assertRedirect(route('sandbox.index'));
        $response->assertSessionHasErrors([
            'sandbox' => __('sandbox.errors.active_sessions_per_ip_limit_reached'),
        ]);
    }

    #[Test]
    public function 同時アクティブセッションの上限を超えると発行を拒否する(): void
    {
        $activeLimit = (int) config('sandbox.limits.active_sessions');

        for ($i = 0; $i < $activeLimit; $i++) {
            $user = User::factory()->create();
            SandboxSession::query()->create([
                'token' => str_repeat(dechex($i + 1), 64),
                'user_id' => $user->id,
                'seed_type' => 'pre_init',
                'issued_ip' => sprintf('198.51.100.%d', $i + 1),
                'expires_at' => now()->addHour(),
            ]);
        }

        $response = $this
            ->from(route('sandbox.index'))
            ->withServerVariables(['REMOTE_ADDR' => '198.51.100.250'])
            ->post(route('sandbox.issue'), [
                'seed_type' => 'pre_init',
            ]);

        $response->assertRedirect(route('sandbox.index'));
        $response->assertSessionHasErrors([
            'sandbox' => __('sandbox.errors.active_sessions_limit_reached'),
        ]);
        $this->assertSame($activeLimit, SandboxSession::query()->count());
    }

    #[Test]
    public function 日次発行上限を超えると発行を拒否する(): void
    {
        $dailyLimit = (int) config('sandbox.limits.daily_issues');

        for ($i = 0; $i < $dailyLimit; $i++) {
            $user = User::factory()->create();
            SandboxSession::query()->create([
                'token' => str_repeat(dechex($i + 1), 64),
                'user_id' => $user->id,
                'seed_type' => 'pre_init',
                'issued_ip' => sprintf('198.51.100.%d', $i + 1),
                // 期限切れにして active 上限には抵触させず、日次上限だけを試験する。
                'expires_at' => now()->subMinute(),
            ]);
        }

        $response = $this
            ->from(route('sandbox.index'))
            ->withServerVariables(['REMOTE_ADDR' => '198.51.100.250'])
            ->post(route('sandbox.issue'), [
                'seed_type' => 'pre_init',
            ]);

        $response->assertRedirect(route('sandbox.index'));
        $response->assertSessionHasErrors([
            'sandbox' => __('sandbox.errors.daily_issue_limit_reached'),
        ]);
        $this->assertSame($dailyLimit, SandboxSession::query()->count());
    }

    #[Test]
    public function 未知のトークンでenterすると期限切れ画面に遷移する(): void
    {
        $response = $this->get(route('sandbox.enter', ['token' => str_repeat('f', 64)]));

        $response->assertRedirect(route('sandbox.expired'));
        $this->assertGuest();
    }

    #[Test]
    public function 期限切れトークンでenterすると期限切れ画面に遷移する(): void
    {
        $user = User::factory()->create();
        $user->createBusinessUnitWithDefaults(['name' => 'Sandbox 事業']);

        $sandboxSession = SandboxSession::query()->create([
            'token' => str_repeat('c', 64),
            'user_id' => $user->id,
            'seed_type' => 'pre_init',
            'issued_ip' => '203.0.113.30',
            'expires_at' => now()->subMinute(),
        ]);

        $response = $this->get(route('sandbox.enter', ['token' => $sandboxSession->token]));

        $response->assertRedirect(route('sandbox.expired'));
        $this->assertGuest();
    }

    #[Test]
    public function ログアウトでsandboxトークンがセッションから消える(): void
    {
        $user = User::factory()->create();
        $user->createBusinessUnitWithDefaults(['name' => 'Sandbox 事業']);

        $sandboxSession = SandboxSession::query()->create([
            'token' => str_repeat('d', 64),
            'user_id' => $user->id,
            'seed_type' => 'pre_init',
            'issued_ip' => '203.0.113.40',
            'expires_at' => now()->addHour(),
        ]);

        $this
            ->actingAs($user)
            ->withSession([SandboxSession::SESSION_TOKEN_KEY => $sandboxSession->token])
            ->post(route('logout'));

        $this->assertGuest();
        $this->assertNull(session(SandboxSession::SESSION_TOKEN_KEY));
    }

    #[Test]
    public function 新規enterでは既存のセッションデータが破棄される(): void
    {
        $user = User::factory()->create();
        $user->createBusinessUnitWithDefaults(['name' => 'Sandbox 事業']);

        $sandboxSession = SandboxSession::query()->create([
            'token' => str_repeat('9', 64),
            'user_id' => $user->id,
            'seed_type' => 'pre_init',
            'issued_ip' => '203.0.113.60',
            'expires_at' => now()->addHour(),
        ]);

        // セッション固定化を想定して、事前に既知のキー・値をセッションに埋め込む。
        // enter() が session()->invalidate() + login() の regenerate(true) を通せば
        // 古いセッションデータは破棄されているはず。
        $response = $this
            ->withSession(['attacker_planted' => 'must-be-destroyed'])
            ->get(route('sandbox.enter', ['token' => $sandboxSession->token]));

        $response->assertRedirect(route('initialize'));
        $this->assertAuthenticatedAs($user);
        $this->assertNull(session('attacker_planted'));
        $this->assertSame($sandboxSession->token, session(SandboxSession::SESSION_TOKEN_KEY));
    }

    #[Test]
    public function 同じ利用者による再enterはログイン状態とトークンを維持する(): void
    {
        $user = User::factory()->create();
        $user->createBusinessUnitWithDefaults(['name' => 'Sandbox 事業']);

        $sandboxSession = SandboxSession::query()->create([
            'token' => str_repeat('e', 64),
            'user_id' => $user->id,
            'seed_type' => 'pre_init',
            'issued_ip' => '203.0.113.50',
            'expires_at' => now()->addHour(),
        ]);

        // 既に同じ sandbox ユーザーでログイン済みかつ同じトークンが session にある状態で、
        // 再度 enter() を呼んでも logout/login の副作用を発生させないことを検証する。
        $response = $this
            ->actingAs($user)
            ->withSession([SandboxSession::SESSION_TOKEN_KEY => $sandboxSession->token])
            ->get(route('sandbox.enter', ['token' => $sandboxSession->token]));

        $response->assertRedirect(route('initialize'));
        $this->assertAuthenticatedAs($user);
        $this->assertSame($sandboxSession->token, session(SandboxSession::SESSION_TOKEN_KEY));
    }

    private function sandboxRemainingTimeLabel(CarbonInterface $expiresAt): string
    {
        $remainingSeconds = max(0, now()->diffInSeconds($expiresAt, false));
        $remainingMinutesTotal = (int) ceil($remainingSeconds / 60);
        $remainingHours = intdiv($remainingMinutesTotal, 60);
        $remainingMinutes = $remainingMinutesTotal % 60;

        return __('sandbox.banner.remaining_time', [
            'hours' => $remainingHours,
            'minutes' => $remainingMinutes,
        ]);
    }
}
