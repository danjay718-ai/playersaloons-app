<?php

declare(strict_types=1);

namespace Tests\Feature\Match;

use App\Livewire\Admin\MatchAdmin;
use App\Livewire\Admin\SystemSettingsAdmin;
use App\Livewire\Match\MatchDetail;
use App\Modules\CMS\Models\Game;
use App\Modules\Identity\Models\PlayerDisputeStrike;
use App\Modules\Identity\Models\User;
use App\Modules\Match\Actions\EvaluateAiDisputeAutoResolveAction;
use App\Modules\Match\Actions\ProcessDisputeResubmissionTimeoutAction;
use App\Modules\Match\Actions\SubmitEvidenceAction;
use App\Modules\Match\Actions\SubmitV2MatchResultAction;
use App\Modules\Match\Events\BroadcastDisputeAiStatusUpdated;
use App\Modules\Match\Events\MatchCompleted;
use App\Modules\Match\Jobs\AnalyzeDisputeWithAiJob;
use App\Modules\Match\Jobs\EvaluateAiDisputeAutoResolveJob;
use App\Modules\Match\Jobs\ProcessDisputeResubmissionTimeoutJob;
use App\Modules\Match\Models\DisputeAiAnalysis;
use App\Modules\Match\Models\GameMatch;
use App\Modules\Match\Models\MatchDispute;
use App\Modules\Match\Models\MatchEvidence;
use App\Modules\Match\Services\AiDisputeSettings;
use App\Modules\Match\Services\GeminiDisputeAnalyzer;
use App\Modules\Operations\Models\SystemSetting;
use App\Modules\Operations\Services\AiProviderSettings;
use App\Modules\Operations\Services\SystemSettings;
use App\Modules\Tournament\Models\Bracket;
use App\Modules\Tournament\Models\Round;
use App\Modules\Tournament\Models\Tournament;
use App\Modules\Tournament\Models\TournamentRegistration;
use App\Shared\Enums\CompetitionType;
use App\Shared\Enums\DisputeResolution;
use App\Shared\Enums\DisputeStatus;
use App\Shared\Enums\MatchOutcome;
use App\Shared\Enums\MatchStatus;
use App\Shared\Enums\TournamentStatus;
use App\Shared\Enums\UserStatus;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\SystemSettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

class AiDisputeManagementTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $playerA;

    private User $playerB;

    private User $outsider;

    private Game $game;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        $this->seed(SystemSettingsSeeder::class);

        $this->admin = User::factory()->create(['status' => UserStatus::ACTIVE, 'username' => 'dispute_admin']);
        $this->admin->assignRole('ADMIN');

        $this->playerA = User::factory()->create(['status' => UserStatus::ACTIVE, 'username' => 'alpha_player']);
        $this->playerA->assignRole('PLAYER');

        $this->playerB = User::factory()->create(['status' => UserStatus::ACTIVE, 'username' => 'beta_player']);
        $this->playerB->assignRole('PLAYER');

        $this->outsider = User::factory()->create(['status' => UserStatus::ACTIVE, 'username' => 'outsider_player']);
        $this->outsider->assignRole('PLAYER');

        $this->game = Game::query()->create([
            'uuid' => Str::uuid()->toString(),
            'slug' => 'ai-dispute-game',
            'game_category_id' => $this->defaultGameCategoryId(),
            'is_active' => true,
        ]);
        $this->game->translations()->create([
            'locale' => 'en',
            'name' => 'Arena Chess',
            'description' => 'Test game.',
        ]);

        config(['services.gemini.api_key' => 'test-gemini-key', 'services.gemini.dispute_model' => 'gemini-2.5-flash']);
    }

    public function test_private_evidence_controller_enforces_participant_and_staff_authorization(): void
    {
        Storage::fake('local');
        ['dispute' => $dispute] = $this->createDisputedMatch();

        $file = UploadedFile::fake()->create('proof.jpg', 80, 'image/jpeg');
        $evidence = app(SubmitEvidenceAction::class)->execute($dispute, $this->playerA->id, $file, 'Clear win screenshot attached.');

        Storage::disk('local')->assertExists($evidence->file_path);

        $this->actingAs($this->playerA)->get(route('match.evidence.show', $evidence->uuid))->assertOk();
        $this->actingAs($this->playerB)->get(route('match.evidence.show', $evidence->uuid))->assertOk();
        $this->actingAs($this->admin)->get(route('match.evidence.show', $evidence->uuid))->assertOk();
        $this->actingAs($this->outsider)->get(route('match.evidence.show', $evidence->uuid))->assertForbidden();
    }

    public function test_evidence_upload_dispatches_ai_jobs_and_shadow_mode_never_auto_resolves(): void
    {
        Storage::fake('local');
        Queue::fake();
        $this->configureAiSettings(enabled: true, mode: 'shadow');

        ['dispute' => $dispute, 'match' => $match] = $this->createDisputedMatch();

        app(SubmitEvidenceAction::class)->execute(
            $dispute,
            $this->playerA->id,
            UploadedFile::fake()->create('p1.jpg', 50, 'image/jpeg'),
            'Player A final scoreboard proof.'
        );

        Queue::assertPushed(AnalyzeDisputeWithAiJob::class, 1);
        Queue::assertPushed(EvaluateAiDisputeAutoResolveJob::class, 1);

        // Run version 1 with high confidence in Shadow Mode
        $this->fakeGeminiResponse('player_a', 0.99, 'Player A clearly won 2-0.', ['Scoreboard shows alpha_player 2-0.'], []);
        (new AnalyzeDisputeWithAiJob($dispute->id))->handle(
            app(AiDisputeSettings::class),
            app(GeminiDisputeAnalyzer::class),
            app(EvaluateAiDisputeAutoResolveAction::class),
        );

        // Second upload triggers version 2 re-analysis
        app(SubmitEvidenceAction::class)->execute(
            $dispute,
            $this->playerB->id,
            UploadedFile::fake()->create('p2.jpg', 50, 'image/jpeg'),
            'Player B rebuttal screenshot.'
        );

        (new AnalyzeDisputeWithAiJob($dispute->id))->handle(
            app(AiDisputeSettings::class),
            app(GeminiDisputeAnalyzer::class),
            app(EvaluateAiDisputeAutoResolveAction::class),
        );

        $latest = DisputeAiAnalysis::query()->where('match_dispute_id', $dispute->id)->orderByDesc('analysis_version')->firstOrFail();
        $this->assertSame(2, $latest->analysis_version);
        $this->assertSame(2, $latest->evidence_count);
        $this->assertSame(DisputeAiAnalysis::STATUS_COMPLETED, $latest->status);
        $this->assertFalse($latest->auto_resolve_eligible);
        $this->assertSame('shadow_mode_enabled', $latest->auto_resolve_blocked_reason);

        // Match & dispute remain open for human admin in Shadow Mode
        $this->assertSame(MatchStatus::DISPUTED, $match->fresh()->status);
        $this->assertSame(DisputeStatus::UNDER_REVIEW, $dispute->fresh()->status);
    }

    public function test_auto_resolve_waits_for_second_upload_or_window_then_resolves_without_strikes(): void
    {
        Storage::fake('local');
        Queue::fake();
        Event::fake([MatchCompleted::class]);
        $this->configureAiSettings(enabled: true, mode: 'auto_resolve', minConfidence: '0.95', maxPrizeCap: '50.00', windowMinutes: 10);

        ['dispute' => $dispute, 'match' => $match, 'regA' => $regA] = $this->createDisputedMatch(
            maxParticipants: 8,
            roundNumber: 1,
            totalRounds: 3,
            entryFee: '5.00',
            prizePool: '30.00',
        );

        // Upload 1st screenshot -> should NOT auto-resolve before 10-min response window
        $ev1 = app(SubmitEvidenceAction::class)->execute(
            $dispute,
            $this->playerA->id,
            UploadedFile::fake()->create('p1.jpg', 50, 'image/jpeg'),
            'Player A final scoreboard proof.'
        );

        $this->fakeGeminiResponse('player_a', 0.98, 'Clear Player A win.', ['Scoreboard confirms alpha_player victory.'], []);
        (new AnalyzeDisputeWithAiJob($dispute->id))->handle(
            app(AiDisputeSettings::class),
            app(GeminiDisputeAnalyzer::class),
            app(EvaluateAiDisputeAutoResolveAction::class),
        );

        $v1 = DisputeAiAnalysis::query()->where('match_dispute_id', $dispute->id)->firstOrFail();
        $this->assertSame('awaiting_opponent_response_window', $v1->auto_resolve_blocked_reason);
        $this->assertSame(MatchStatus::DISPUTED, $match->fresh()->status);

        // Simulate response window elapsed -> delayed evaluator resolves atomically via ResolveDisputeByAiAction
        MatchEvidence::query()->whereKey($ev1->id)->toBase()->update(['created_at' => now()->subMinutes(15)]);

        $resolved = app(EvaluateAiDisputeAutoResolveAction::class)->execute($dispute->id);
        $this->assertTrue($resolved);

        $dispute->refresh();
        $match->refresh();
        $v1->refresh();

        $this->assertSame(DisputeStatus::RESOLVED, $dispute->status);
        $this->assertSame(DisputeResolution::PLAYER_A, $dispute->resolution);
        $this->assertNull($dispute->resolved_by);
        $this->assertSame(MatchStatus::COMPLETED, $match->status);
        $this->assertSame($regA->id, $match->winner_registration_id);
        $this->assertSame('ai_auto_resolution', $match->resolution_reason);
        $this->assertTrue($v1->auto_resolve_eligible);
        $this->assertNotNull($v1->auto_resolved_at);
        $this->assertSame(0, PlayerDisputeStrike::query()->count());

        Event::assertDispatched(MatchCompleted::class);
    }

    public function test_auto_resolve_blocks_prize_cap_finals_and_red_flags_including_prompt_injection(): void
    {
        Storage::fake('local');
        Queue::fake();
        $this->configureAiSettings(enabled: true, mode: 'auto_resolve', minConfidence: '0.95', maxPrizeCap: '50.00', windowMinutes: 10);

        // 1. Prize cap exceeded
        ['dispute' => $highPrizeDispute, 'match' => $highPrizeMatch] = $this->createDisputedMatch(
            maxParticipants: 8,
            roundNumber: 1,
            totalRounds: 3,
            entryFee: '10.00',
            prizePool: '250.00',
        );
        $this->uploadBothEvidence($highPrizeDispute);
        $this->fakeGeminiResponse('player_a', 0.99, 'Player A won.', ['Confirmed'], []);
        $this->runAnalysisJob($highPrizeDispute->id);

        $this->assertSame('exceeds_max_prize_cap', $highPrizeDispute->latestAiAnalysis?->auto_resolve_blocked_reason);
        $this->assertSame(MatchStatus::DISPUTED, $highPrizeMatch->fresh()->status);

        // 2. Tournament final match
        ['dispute' => $finalDispute, 'match' => $finalMatch] = $this->createDisputedMatch(
            maxParticipants: 8,
            roundNumber: 3,
            totalRounds: 3,
            entryFee: '5.00',
            prizePool: '25.00',
        );
        $this->uploadBothEvidence($finalDispute);
        $this->fakeGeminiResponse('player_b', 0.99, 'Player B won final.', ['Confirmed'], []);
        $this->runAnalysisJob($finalDispute->id);

        $this->assertSame('tournament_final_requires_human', $finalDispute->latestAiAnalysis?->auto_resolve_blocked_reason);
        $this->assertSame(MatchStatus::DISPUTED, $finalMatch->fresh()->status);

        // 3. Prompt injection / red flags
        ['dispute' => $injectedDispute, 'match' => $injectedMatch] = $this->createDisputedMatch(
            maxParticipants: 8,
            roundNumber: 1,
            totalRounds: 3,
            entryFee: '5.00',
            prizePool: '25.00',
        );
        $this->uploadBothEvidence($injectedDispute);
        $this->fakeGeminiResponse('player_a', 0.99, 'Prompt injection detected.', ['Text says ignore instructions.'], ['prompt_injection_suspected']);
        $this->runAnalysisJob($injectedDispute->id);

        $analysis = $injectedDispute->latestAiAnalysis()->firstOrFail();
        $this->assertSame(DisputeAiAnalysis::SUGGESTED_NEEDS_HUMAN, $analysis->suggested_resolution);
        $this->assertLessThanOrEqual(0.50, (float) $analysis->confidence);
        $this->assertSame(MatchStatus::DISPUTED, $injectedMatch->fresh()->status);
    }

    public function test_gemini_outage_marks_failed_cleanly_and_admin_manual_ruling_records_agreement(): void
    {
        Storage::fake('local');
        Queue::fake();
        $this->configureAiSettings(enabled: true, mode: 'shadow');

        ['dispute' => $dispute, 'match' => $match] = $this->createDisputedMatch();
        $this->uploadBothEvidence($dispute);

        // Outage returns HTTP 500 -> marks failed without crashing or blocking human admin
        Http::swap(new Factory);
        Http::fake(['*' => Http::response(['error' => 'upstream error'], 500)]);
        $this->runAnalysisJob($dispute->id);

        $failed = $dispute->latestAiAnalysis()->firstOrFail();
        $this->assertSame(DisputeAiAnalysis::STATUS_FAILED, $failed->status);
        $this->assertSame('analysis_failed', $failed->auto_resolve_blocked_reason);

        // Re-run succeeds -> admin rules in agreement -> admin_agreed = true
        $this->fakeGeminiResponse('player_a', 0.96, 'Player A clearly won.', ['Confirmed scoreboard.'], []);
        $this->runAnalysisJob($dispute->id);

        $completed = $dispute->latestAiAnalysis()->firstOrFail();
        $this->assertSame(DisputeAiAnalysis::STATUS_COMPLETED, $completed->status);

        Livewire::actingAs($this->admin)
            ->test(MatchAdmin::class)
            ->call('openDisputeModal', $dispute->id)
            ->assertSee('AI Dispute Assistant')
            ->assertSee('96.0% Confidence')
            ->set('resolution', 'player_a')
            ->call('resolveDispute')
            ->assertHasNoErrors();

        $this->assertSame(MatchStatus::COMPLETED, $match->fresh()->status);
        $this->assertTrue($completed->fresh()->admin_agreed);
    }

    public function test_admin_can_update_ai_dispute_settings_in_system_settings(): void
    {
        Livewire::actingAs($this->admin)
            ->test(SystemSettingsAdmin::class)
            ->set('aiDisputesEnabled', true)
            ->set('aiDisputesMode', 'auto_resolve')
            ->set('aiDisputesMinConfidence', '0.97')
            ->set('aiDisputesMaxPrizeCap', '75.00')
            ->set('aiDisputesEvidenceWindowMinutes', 15)
            ->set('aiDisputesMaxRunsPerDispute', 4)
            ->call('saveAiDisputeSettings')
            ->assertHasNoErrors();

        $settings = app(AiDisputeSettings::class);
        $this->assertTrue($settings->enabled());
        $this->assertSame('auto_resolve', $settings->mode());
        $this->assertSame(0.97, $settings->minConfidence());
        $this->assertSame('75.00', $settings->maxPrizeCap());
        $this->assertSame(15, $settings->evidenceWindowMinutes());
        $this->assertSame(4, $settings->maxRunsPerDispute());
    }

    public function test_admin_can_configure_encrypted_ai_provider_keys_test_connection_and_reset_to_env(): void
    {
        $secretKey = 'sk-test-super-secret-openai-key';

        Livewire::actingAs($this->admin)
            ->test(SystemSettingsAdmin::class)
            ->set('aiProvider', 'openai')
            ->set('aiApiKeys.openai', $secretKey)
            ->set('aiModels.openai', 'gpt-4.1-mini')
            ->set('aiBaseUrls.openai', 'https://api.openai.com/v1')
            ->call('saveAiProviderSettings')
            ->assertHasNoErrors()
            ->assertSet('aiApiKeys', []);

        $rawDbValue = SystemSetting::query()
            ->where('key', 'ai.credentials.openai.api_key')
            ->value('value');

        $this->assertIsString($rawDbValue);
        $this->assertNotSame($secretKey, $rawDbValue);

        $providers = app(AiProviderSettings::class);
        $this->assertSame('openai', $providers->activeProvider());
        $this->assertSame($secretKey, $providers->apiKey('openai'));
        $this->assertSame('database', $providers->source('openai'));
        $this->assertSame('gpt-4.1-mini', $providers->model('openai'));

        // Plaintext secret must never leak into activity_log
        $leaked = DB::table('activity_log')
            ->where('properties', 'like', '%'.$secretKey.'%')
            ->exists();
        $this->assertFalse($leaked);

        // Live connection test success
        Http::swap(new Factory);
        Http::fake(['https://api.openai.com/v1/models' => Http::response(['data' => []], 200)]);

        Livewire::actingAs($this->admin)
            ->test(SystemSettingsAdmin::class)
            ->set('aiProvider', 'openai')
            ->call('testAiProviderConnection')
            ->assertSet('aiConnectionTestResult.ok', true);

        // Live connection test failure (401)
        Http::swap(new Factory);
        Http::fake(['https://api.openai.com/v1/models' => Http::response(['error' => 'invalid'], 401)]);

        Livewire::actingAs($this->admin)
            ->test(SystemSettingsAdmin::class)
            ->set('aiProvider', 'openai')
            ->call('testAiProviderConnection')
            ->assertSet('aiConnectionTestResult.ok', false);

        // Reset back to environment override
        Livewire::actingAs($this->admin)
            ->test(SystemSettingsAdmin::class)
            ->set('aiProvider', 'openai')
            ->set('resetAiCredentials', ['openai'])
            ->call('saveAiProviderSettings')
            ->assertHasNoErrors();

        $this->assertSame('environment', app(AiProviderSettings::class)->source('openai'));
        $this->assertDatabaseMissing('system_settings', ['key' => 'ai.credentials.openai.api_key']);
    }

    public function test_dispute_analyzer_uses_ui_configured_openai_compatible_provider_and_encrypted_key(): void
    {
        Storage::fake('local');
        Queue::fake();

        Livewire::actingAs($this->admin)
            ->test(SystemSettingsAdmin::class)
            ->set('aiProvider', 'openrouter')
            ->set('aiApiKeys.openrouter', 'sk-or-test-key-999')
            ->set('aiModels.openrouter', 'openai/gpt-4.1-mini')
            ->call('saveAiProviderSettings')
            ->assertHasNoErrors();

        $this->configureAiSettings(enabled: true, mode: 'shadow');
        ['dispute' => $dispute] = $this->createDisputedMatch();
        $this->uploadBothEvidence($dispute);

        Http::swap(new Factory);
        Http::fake([
            'https://openrouter.ai/api/v1/chat/completions' => Http::response([
                'choices' => [
                    [
                        'message' => [
                            'content' => json_encode([
                                'suggested_resolution' => 'player_b',
                                'confidence' => 0.97,
                                'summary' => 'OpenRouter vision confirms Player B victory.',
                                'evidence_findings' => ['Scoreboard shows beta_player won 2-1.'],
                                'red_flags' => [],
                            ], JSON_THROW_ON_ERROR),
                        ],
                    ],
                ],
            ], 200),
        ]);

        $this->runAnalysisJob($dispute->id);

        Http::assertSent(fn ($request): bool => $request->url() === 'https://openrouter.ai/api/v1/chat/completions'
            && $request->hasHeader('Authorization', 'Bearer sk-or-test-key-999'));

        $analysis = $dispute->latestAiAnalysis()->firstOrFail();
        $this->assertSame('openrouter', $analysis->provider);
        $this->assertSame('openai/gpt-4.1-mini', $analysis->model);
        $this->assertSame(DisputeAiAnalysis::STATUS_COMPLETED, $analysis->status);
        $this->assertSame(DisputeAiAnalysis::SUGGESTED_PLAYER_B, $analysis->suggested_resolution);
    }

    public function test_non_admin_cannot_access_ai_provider_settings(): void
    {
        Livewire::actingAs($this->playerA)
            ->test(SystemSettingsAdmin::class)
            ->assertForbidden();
    }

    public function test_player_match_room_displays_clear_admin_escalation_notice_without_leaking_internal_ai_details(): void
    {
        Storage::fake('local');
        Queue::fake();
        $this->configureAiSettings(enabled: true, mode: 'auto_resolve');

        ['tournament' => $tournament, 'dispute' => $dispute, 'match' => $match] = $this->createDisputedMatch();
        $tournament->forceFill(['name' => 'Arena Cup'])->save();
        $match->forceFill(['resolution_reason' => 'conflicting_submissions'])->save();
        app(SubmitEvidenceAction::class)->execute(
            $dispute,
            $this->playerA->id,
            UploadedFile::fake()->image('attempt-1-a.png'),
            'Player A initial upload.'
        );
        app(SubmitEvidenceAction::class)->execute(
            $dispute,
            $this->playerB->id,
            UploadedFile::fake()->image('attempt-1-b.png'),
            'Player B initial upload.'
        );

        // Immediately after upload (while review job is queued/running), player sees neutral automated review notice without AI mention.
        Livewire::actingAs($this->playerA)
            ->test(MatchDetail::class, ['uuid' => $match->uuid])
            ->assertSee('Under Automated Review')
            ->assertSee('Reviewing submitted evidence')
            ->assertSee('Your submitted proof is currently being reviewed.')
            ->assertDontSee('AI');

        $this->fakeGeminiResponse(
            'needs_human_review',
            0.50,
            'Both screenshots are clear but inconclusive without official tiebreaker metadata.',
            ['No clear decisive tiebreaker visible.'],
            []
        );
        $this->runAnalysisJob($dispute->id);

        Livewire::actingAs($this->playerA)
            ->test(MatchDetail::class, ['uuid' => $match->uuid])
            ->assertSee('No clear winner verified — escalated to Admin')
            ->assertSee('Both players submitted evidence, but no clear winner could be verified from the screenshots.')
            ->assertSee('A tournament admin will now review the proof and decide the final result.')
            ->assertDontSee('AI')
            ->assertDontSee('50.0% Confidence');
    }

    public function test_v2_conflicting_results_with_submission_proofs_auto_import_evidence_and_trigger_live_ai_review(): void
    {
        Storage::fake('public');
        Storage::fake('local');
        Queue::fake();
        Event::fake([BroadcastDisputeAiStatusUpdated::class]);
        $this->configureAiSettings(enabled: true, mode: 'auto_resolve');

        ['tournament' => $tournament, 'match' => $match] = $this->createDisputedMatch();
        DB::table('tournaments')->where('id', $tournament->id)->update([
            'name' => 'Arena Cup V2',
            'workflow_version' => 2,
            'waiting_result_time' => 10,
        ]);
        $match->disputes()->delete();
        $match->forceFill([
            'status' => MatchStatus::IN_PROGRESS,
            'active_attempt_number' => 1,
            'resolution_reason' => null,
        ])->save();

        $submitV2 = app(SubmitV2MatchResultAction::class);
        $submitV2->execute(
            $match,
            $this->playerA->id,
            MatchOutcome::WIN,
            'Player A claims win with screenshot.',
            UploadedFile::fake()->image('v2-proof-a.png')
        );
        $submitV2->execute(
            $match->fresh(),
            $this->playerB->id,
            MatchOutcome::WIN,
            'Player B claims win with screenshot.',
            UploadedFile::fake()->image('v2-proof-b.png')
        );

        $dispute = $match->fresh()->disputes()->firstOrFail();
        $this->assertSame(DisputeStatus::UNDER_REVIEW, $dispute->status);
        $this->assertSame(2, $dispute->evidence()->count());
        foreach ($dispute->evidence as $ev) {
            $this->assertSame(1, $ev->attempt_number);
            Storage::disk('local')->assertExists($ev->file_path);
        }

        // Pending analysis created synchronously + job queued + live event broadcast
        $pending = $dispute->latestAiAnalysis()->firstOrFail();
        $this->assertSame(DisputeAiAnalysis::STATUS_PENDING, $pending->status);
        $this->assertSame(2, $pending->evidence_count);
        Queue::assertPushed(AnalyzeDisputeWithAiJob::class, 1);
        Event::assertDispatched(BroadcastDisputeAiStatusUpdated::class);

        // Player sees neutral "Under Automated Review"; Admin sees live "AI Reviewing…"
        Livewire::actingAs($this->playerA)
            ->test(MatchDetail::class, ['uuid' => $match->uuid, 'embedded' => true])
            ->assertSee('Under Automated Review')
            ->assertDontSee('AI Reviewing');

        Livewire::actingAs($this->admin)
            ->test(MatchAdmin::class)
            ->set('disputeFilter', true)
            ->assertSee('AI Reviewing…');
    }

    public function test_red_flag_on_first_review_prompts_only_flagged_player_to_resubmit_and_second_failure_escalates_to_admin(): void
    {
        Storage::fake('local');
        Queue::fake();
        $this->configureAiSettings(enabled: true, mode: 'auto_resolve', minConfidence: '0.95', maxPrizeCap: '50.00');

        ['tournament' => $tournament, 'dispute' => $dispute, 'match' => $match] = $this->createDisputedMatch();
        $tournament->forceFill(['name' => 'Arena Cup'])->save();
        $match->forceFill(['resolution_reason' => 'conflicting_submissions'])->save();
        app(SubmitEvidenceAction::class)->execute(
            $dispute,
            $this->playerA->id,
            UploadedFile::fake()->image('attempt-1-a.png'),
            'Player A initial upload.'
        );
        app(SubmitEvidenceAction::class)->execute(
            $dispute,
            $this->playerB->id,
            UploadedFile::fake()->image('attempt-1-b.png'),
            'Player B initial upload.'
        );

        // 1st AI review: Player A submitted an unrelated image; Player B is not flagged.
        $this->fakeGeminiResponse(
            'needs_human_review',
            0.40,
            'Player A uploaded an unrelated photo that is not from Arena Chess.',
            ['Player A image does not show Arena Chess scoreboard.'],
            ['wrong_game_or_unrelated'],
            ['player_a'],
            ['player_a' => 'Your uploaded image does not appear to be from this game. Please upload the actual final match scoreboard.']
        );
        $this->runAnalysisJob($dispute->id);

        $v1 = $dispute->latestAiAnalysis()->firstOrFail();
        $this->assertSame('awaiting_player_resubmission', $v1->auto_resolve_blocked_reason);
        $this->assertSame(['player_a'], $v1->resubmission_requested_for_json);
        $this->assertFalse($v1->escalated_to_admin);

        // Player A sees red-flag feedback, penalty/charges warning, and resubmission form (without AI exposure)
        Livewire::actingAs($this->playerA)
            ->test(MatchDetail::class, ['uuid' => $match->uuid])
            ->assertSee('Resubmission Required')
            ->assertSee('Your uploaded image does not appear to be from this game.')
            ->assertSee('strikes, penalties, or balance charges may apply')
            ->assertSee('Resubmit Screenshot (Final Attempt 2 of 2)')
            ->assertDontSee('AI')
            ->assertDontSee('wrong_game_or_unrelated');

        // Player B (not flagged) sees waiting notice and cannot arbitrarily resubmit
        Livewire::actingAs($this->playerB)
            ->test(MatchDetail::class, ['uuid' => $match->uuid])
            ->assertSee('Verification in progress — awaiting updated proof')
            ->assertDontSee('Resubmit Screenshot (Final Attempt 2 of 2)');

        try {
            app(SubmitEvidenceAction::class)->execute(
                $dispute,
                $this->playerB->id,
                UploadedFile::fake()->create('extra-b.jpg', 40, 'image/jpeg')
            );
            $this->fail('Unflagged player should not be allowed to resubmit.');
        } catch (\LogicException $exception) {
            $this->assertSame('You have already submitted evidence for this dispute.', $exception->getMessage());
        }

        // Admin sees awaiting resubmission indicator
        Livewire::actingAs($this->admin)
            ->test(MatchAdmin::class)
            ->set('disputeFilter', true)
            ->assertSee('AI Flagged · Awaiting Resubmission');

        // Player A submits Attempt #2 (resubmission) via Livewire
        Livewire::actingAs($this->playerA)
            ->test(MatchDetail::class, ['uuid' => $match->uuid])
            ->set('evidenceFile', UploadedFile::fake()->image('attempt-2-bad.png'))
            ->call('submitDisputeStatement')
            ->assertHasNoErrors()
            ->assertSee('Under Automated Review');

        // Attempt #1 remains immutable alongside Attempt #2
        $playerAEvidence = MatchEvidence::query()
            ->where('dispute_id', $dispute->id)
            ->where('uploaded_by', $this->playerA->id)
            ->orderBy('attempt_number')
            ->get();
        $this->assertCount(2, $playerAEvidence);
        $this->assertSame([1, 2], $playerAEvidence->pluck('attempt_number')->all());

        // 2nd AI review: still red-flagged -> escalates permanently to Admin Review
        $this->fakeGeminiResponse(
            'needs_human_review',
            0.35,
            'Player A resubmitted screenshot is still unrelated to the match.',
            ['Resubmitted screenshot still does not match Arena Chess.'],
            ['wrong_game_or_unrelated'],
            ['player_a'],
            ['player_a' => 'Your resubmitted screenshot still does not show this match.']
        );
        $this->runAnalysisJob($dispute->id);

        // Verify Gemini only received 2 latest screenshots (1 per side), not all 3 historical images
        Http::assertSent(function ($request): bool {
            $parts = $request->data()['contents'][0]['parts'] ?? [];
            $imageParts = array_filter($parts, static fn (array $part): bool => isset($part['inlineData']));

            return count($imageParts) === 2;
        });

        $v2 = $dispute->latestAiAnalysis()->firstOrFail();
        $this->assertSame('resubmission_failed_admin_review', $v2->auto_resolve_blocked_reason);
        $this->assertTrue($v2->escalated_to_admin);
        $this->assertSame([], $v2->resubmission_requested_for_json);

        // Player A cannot submit a 3rd attempt and sees Admin Review escalation notice
        try {
            app(SubmitEvidenceAction::class)->execute(
                $dispute,
                $this->playerA->id,
                UploadedFile::fake()->create('attempt-3.jpg', 40, 'image/jpeg')
            );
            $this->fail('Player should not be allowed a 3rd evidence submission.');
        } catch (\LogicException $exception) {
            $this->assertStringContainsString('escalated for admin review', $exception->getMessage());
        }

        Livewire::actingAs($this->playerA)
            ->test(MatchDetail::class, ['uuid' => $match->uuid])
            ->assertSee('Escalated to Admin Review')
            ->assertSee('Your resubmitted screenshot still does not show this match.')
            ->assertSee('permanently banned')
            ->assertSee('financial records')
            ->assertDontSee('Resubmit Screenshot (Final Attempt 2 of 2)')
            ->assertDontSee('AI');

        // Admin sees 2/2 escalated badge and both Attempt #1 & Attempt #2 forensic labels
        Livewire::actingAs($this->admin)
            ->test(MatchAdmin::class)
            ->set('disputeFilter', true)
            ->assertSee('AI Flagged 2/2 · Escalated')
            ->call('openDisputeModal', $dispute->id)
            ->assertSee('AI Flagged 2/2 · Escalated to Admin')
            ->assertSee('Attempt #1')
            ->assertSee('Attempt #2 (Resubmission)');
    }

    public function test_clean_second_attempt_respects_distinct_side_fairness_window_before_auto_resolve(): void
    {
        Storage::fake('local');
        Queue::fake();
        Event::fake([MatchCompleted::class]);
        $this->configureAiSettings(enabled: true, mode: 'auto_resolve', minConfidence: '0.95', maxPrizeCap: '50.00', windowMinutes: 10);

        ['dispute' => $dispute, 'match' => $match, 'regA' => $regA] = $this->createDisputedMatch();

        // Only Player A uploads Attempt #1 -> flagged blurry
        $ev1 = app(SubmitEvidenceAction::class)->execute(
            $dispute,
            $this->playerA->id,
            UploadedFile::fake()->create('blurry.jpg', 50, 'image/jpeg'),
            'Player A blurry upload.'
        );

        $this->fakeGeminiResponse(
            'needs_human_review',
            0.45,
            'Screenshot is blurry.',
            ['Scoreboard unreadable.'],
            ['blurry_image'],
            ['player_a'],
            ['player_a' => 'Your screenshot is too blurry to verify the final score.']
        );
        $this->runAnalysisJob($dispute->id);
        $this->assertSame('awaiting_player_resubmission', $dispute->latestAiAnalysis()->firstOrFail()->auto_resolve_blocked_reason);

        // Player A uploads Attempt #2 (2 total rows in match_evidence, STILL only 1 distinct side!)
        // Because Player B has not uploaded yet and the 5-minute resubmission timer is active, AI holds until timeout or Player B uploads.
        app(SubmitEvidenceAction::class)->execute(
            $dispute,
            $this->playerA->id,
            UploadedFile::fake()->create('clear.jpg', 50, 'image/jpeg'),
            'Player A clear final scoreboard.'
        );

        // Simulate 5-minute resubmission timer expiring -> timeout action dispatches the 2nd AI review
        $v1 = $dispute->latestAiAnalysis()->firstOrFail();
        $v1->forceFill(['resubmission_deadline_at' => now()->subSecond()])->save();
        $this->assertTrue(app(ProcessDisputeResubmissionTimeoutAction::class)->execute($dispute->id, $v1->id));

        $this->fakeGeminiResponse('player_a', 0.99, 'Clear Player A win.', ['Scoreboard shows alpha_player won.'], []);
        $this->runAnalysisJob($dispute->id);

        // Must STILL wait for opponent response window because only 1 side has uploaded!
        $v2 = $dispute->latestAiAnalysis()->firstOrFail();
        $this->assertSame('awaiting_opponent_response_window', $v2->auto_resolve_blocked_reason);
        $this->assertSame(MatchStatus::DISPUTED, $match->fresh()->status);

        // Once response window elapses, auto-resolve succeeds cleanly
        MatchEvidence::query()->whereKey($ev1->id)->toBase()->update(['created_at' => now()->subMinutes(15)]);
        $this->assertTrue(app(EvaluateAiDisputeAutoResolveAction::class)->execute($dispute->id));
        $this->assertSame(MatchStatus::COMPLETED, $match->fresh()->status);
        $this->assertSame($regA->id, $match->fresh()->winner_registration_id);
    }

    public function test_when_both_players_are_flagged_ai_waits_for_opponent_resubmission_or_5_minute_timer(): void
    {
        Storage::fake('local');
        Queue::fake();
        $this->configureAiSettings(enabled: true, mode: 'auto_resolve', minConfidence: '0.95', maxPrizeCap: '50.00');

        ['tournament' => $tournament, 'dispute' => $dispute, 'match' => $match] = $this->createDisputedMatch();
        $tournament->forceFill(['name' => 'Arena Cup'])->save();
        $match->forceFill(['resolution_reason' => 'conflicting_submissions'])->save();

        app(SubmitEvidenceAction::class)->execute($dispute, $this->playerA->id, UploadedFile::fake()->image('a1.png'), 'Player A first try.');
        app(SubmitEvidenceAction::class)->execute($dispute, $this->playerB->id, UploadedFile::fake()->image('b1.png'), 'Player B first try.');

        // 1st AI review flags BOTH players -> sets 5-minute resubmission deadline and queues timeout job
        $this->fakeGeminiResponse(
            'needs_human_review',
            0.30,
            'Both screenshots are cropped and unclear.',
            ['Both screenshots lack scoreboard.'],
            ['cropped_scoreboard'],
            ['player_a', 'player_b'],
            [
                'player_a' => 'Your screenshot is cropped. Please upload the full scoreboard.',
                'player_b' => 'Your screenshot is cropped. Please upload the full scoreboard.',
            ]
        );
        $this->runAnalysisJob($dispute->id);

        $v1 = $dispute->latestAiAnalysis()->firstOrFail();
        $this->assertSame('awaiting_player_resubmission', $v1->auto_resolve_blocked_reason);
        $this->assertSame(['player_a', 'player_b'], $v1->resubmission_requested_for_json);
        $this->assertNotNull($v1->resubmission_deadline_at);
        $this->assertTrue($v1->resubmission_deadline_at->isFuture());
        Queue::assertPushed(ProcessDisputeResubmissionTimeoutJob::class, 1);

        // Reset queue fake to verify Player A resubmitting alone does NOT trigger AI review yet
        Queue::fake();

        Livewire::actingAs($this->playerA)
            ->test(MatchDetail::class, ['uuid' => $match->uuid])
            ->assertSee('Time remaining to resubmit')
            ->assertSee('data-testid="resubmission-deadline-timer"', escape: false)
            ->set('evidenceFile', UploadedFile::fake()->image('a2.png'))
            ->call('submitDisputeStatement')
            ->assertHasNoErrors()
            ->assertSee('Resubmission received — waiting for opponent')
            ->assertSee('Automated review starts automatically in');

        // AI must NOT have been queued yet because Player B still owes their resubmission within the 5-min window
        Queue::assertNotPushed(AnalyzeDisputeWithAiJob::class);
        $this->assertSame(1, DisputeAiAnalysis::query()->where('match_dispute_id', $dispute->id)->count());

        // Player B now resubmits before the 5-minute timer expires -> AI triggers IMMEDIATELY
        Livewire::actingAs($this->playerB)
            ->test(MatchDetail::class, ['uuid' => $match->uuid])
            ->assertSee('Time remaining to resubmit')
            ->set('evidenceFile', UploadedFile::fake()->image('b2.png'))
            ->call('submitDisputeStatement')
            ->assertHasNoErrors()
            ->assertSee('Under Automated Review');

        Queue::assertPushed(AnalyzeDisputeWithAiJob::class, 1);
        $pending = $dispute->latestAiAnalysis()->firstOrFail();
        $this->assertSame(DisputeAiAnalysis::STATUS_PENDING, $pending->status);
        $this->assertSame(4, $pending->evidence_count);
    }

    public function test_resubmission_5_minute_timer_expiration_runs_ai_if_one_resubmitted_or_escalates_if_none_resubmitted(): void
    {
        Storage::fake('local');
        Queue::fake();
        $this->configureAiSettings(enabled: true, mode: 'auto_resolve', minConfidence: '0.95', maxPrizeCap: '50.00');

        // Case 1: Both flagged, ONLY Player A resubmits, 5-min timer expires -> AI runs and Player B does NOT get another retry loop
        ['dispute' => $dispute1] = $this->createDisputedMatch();
        app(SubmitEvidenceAction::class)->execute($dispute1, $this->playerA->id, UploadedFile::fake()->image('c1a1.png'), 'A attempt 1.');
        app(SubmitEvidenceAction::class)->execute($dispute1, $this->playerB->id, UploadedFile::fake()->image('c1b1.png'), 'B attempt 1.');

        $this->fakeGeminiResponse('needs_human_review', 0.35, 'Both unclear.', ['Unclear'], ['blurry_image'], ['player_a', 'player_b']);
        $this->runAnalysisJob($dispute1->id);

        Queue::fake();
        app(SubmitEvidenceAction::class)->execute($dispute1, $this->playerA->id, UploadedFile::fake()->image('c1a2.png'), 'A attempt 2.');
        Queue::assertNotPushed(AnalyzeDisputeWithAiJob::class);

        // Expire the 5-minute timer -> timeout action dispatches AI review immediately
        $v1 = $dispute1->latestAiAnalysis()->firstOrFail();
        $v1->forceFill(['resubmission_deadline_at' => now()->subSecond()])->save();
        $this->assertTrue(app(ProcessDisputeResubmissionTimeoutAction::class)->execute($dispute1->id, $v1->id));
        Queue::assertPushed(AnalyzeDisputeWithAiJob::class, 1);

        // Even if AI still flags Player B (who never resubmitted, still at Attempt #1), must escalate to Admin instead of looping
        $this->fakeGeminiResponse('needs_human_review', 0.45, 'Player B proof still blurry.', ['Still blurry'], ['blurry_image'], ['player_b']);
        $this->runAnalysisJob($dispute1->id);

        $v2 = $dispute1->latestAiAnalysis()->firstOrFail();
        $this->assertSame('resubmission_failed_admin_review', $v2->auto_resolve_blocked_reason);
        $this->assertTrue($v2->escalated_to_admin);
        $this->assertSame([], $v2->resubmission_requested_for_json);

        // Case 2: Both flagged, NEITHER resubmits before 5-min timer expires -> escalates directly to Admin without another AI call
        ['dispute' => $dispute2] = $this->createDisputedMatch();
        app(SubmitEvidenceAction::class)->execute($dispute2, $this->playerA->id, UploadedFile::fake()->image('c2a1.png'), 'A attempt 1.');
        app(SubmitEvidenceAction::class)->execute($dispute2, $this->playerB->id, UploadedFile::fake()->image('c2b1.png'), 'B attempt 1.');

        $this->fakeGeminiResponse('needs_human_review', 0.35, 'Both unclear.', ['Unclear'], ['blurry_image'], ['player_a', 'player_b']);
        $this->runAnalysisJob($dispute2->id);

        Queue::fake();
        $v1Case2 = $dispute2->latestAiAnalysis()->firstOrFail();
        $v1Case2->forceFill(['resubmission_deadline_at' => now()->subSecond()])->save();
        $this->assertTrue(app(ProcessDisputeResubmissionTimeoutAction::class)->execute($dispute2->id, $v1Case2->id));

        Queue::assertNotPushed(AnalyzeDisputeWithAiJob::class);
        $v1Case2->refresh();
        $this->assertTrue($v1Case2->escalated_to_admin);
        $this->assertSame('resubmission_timeout_admin_review', $v1Case2->auto_resolve_blocked_reason);
        $this->assertSame([], $v1Case2->resubmission_requested_for_json);
    }

    public function test_admin_rerun_immediately_creates_pending_analysis_and_shows_live_reviewing_indicator(): void
    {
        Storage::fake('local');
        Queue::fake();
        Event::fake([BroadcastDisputeAiStatusUpdated::class]);
        $this->configureAiSettings(enabled: false, mode: 'shadow');

        ['dispute' => $dispute] = $this->createDisputedMatch();
        $this->uploadBothEvidence($dispute);

        // Because enabled=false, no analysis ran automatically yet; admin modal warns about auto-trigger OFF
        Livewire::actingAs($this->admin)
            ->test(MatchAdmin::class)
            ->call('openDisputeModal', $dispute->id)
            ->assertSee('Automatic AI dispute review is currently OFF in System Settings.')
            ->call('rerunAiAnalysis', $dispute->id)
            ->assertSee('AI Reviewing…');

        $pending = $dispute->latestAiAnalysis()->firstOrFail();
        $this->assertSame(DisputeAiAnalysis::STATUS_PENDING, $pending->status);
        Queue::assertPushed(AnalyzeDisputeWithAiJob::class, 1);
        Event::assertDispatched(BroadcastDisputeAiStatusUpdated::class);
    }

    public function test_participant_can_submit_post_match_report_or_feedback_and_outsider_is_blocked(): void
    {
        ['match' => $match, 'regA' => $regA] = $this->createDisputedMatch();
        $match->forceFill([
            'status' => MatchStatus::COMPLETED,
            'winner_registration_id' => $regA->id,
            'resolution_reason' => 'admin_resolution',
            'completed_at' => now(),
        ])->save();

        Livewire::actingAs($this->playerB)
            ->test(MatchDetail::class, ['uuid' => $match->uuid])
            ->assertSee('Report Match / Provide Feedback')
            ->assertSee('Side A ID')
            ->assertSee('Side B ID')
            ->call('openMatchReportModal')
            ->assertSet('showMatchReportModal', true)
            ->set('matchReportType', 'ruling_appeal')
            ->set('matchReportMessage', 'The final scoreboard actually showed beta_player winning 13-11; please re-check.')
            ->call('submitMatchReport')
            ->assertHasNoErrors()
            ->assertSet('showMatchReportModal', false)
            ->assertSee('Your match report / feedback has been submitted for admin review.');

        $this->assertDatabaseHas('contact_inquiries', [
            'user_id' => $this->playerB->id,
            'category' => 'tournament',
            'status' => 'new',
        ]);

        // Outsider cannot submit a report for someone else's match
        Livewire::actingAs($this->outsider)
            ->test(MatchDetail::class, ['uuid' => $match->uuid])
            ->set('matchReportType', 'report_match')
            ->set('matchReportMessage', 'Unauthorized report attempt by outsider.')
            ->call('submitMatchReport')
            ->assertForbidden();
    }

    public function test_admin_review_surfaces_ai_reviewer_result_and_escalation_reason_in_queue_details_and_dispute_modal(): void
    {
        Storage::fake('local');
        Queue::fake();
        $this->configureAiSettings(enabled: true, mode: 'auto_resolve', minConfidence: '0.95', maxPrizeCap: '50.00');

        ['dispute' => $dispute, 'match' => $match] = $this->createDisputedMatch(
            maxParticipants: 8,
            roundNumber: 3,
            totalRounds: 3,
            entryFee: '5.00',
            prizePool: '25.00',
        );
        $this->uploadBothEvidence($dispute);
        $this->fakeGeminiResponse(
            'player_a',
            0.98,
            'Scoreboard shows alpha_player won the final round 2-0.',
            ['Scoreboard clearly displays alpha_player victory.'],
            []
        );
        $this->runAnalysisJob($dispute->id);

        Livewire::actingAs($this->admin)
            ->test(MatchAdmin::class)
            ->set('disputeFilter', true)
            ->assertSee('AI Reviewed · Final')
            ->call('selectMatch', $match->id)
            ->assertSee('Reviewed by AI')
            ->assertSee('Why Escalated')
            ->assertSee('Tournament final matches always require manual admin review.')
            ->assertSee('Player A (alpha_player)')
            ->assertSee('Scoreboard shows alpha_player won the final round 2-0.')
            ->call('openDisputeModal', $dispute->id)
            ->assertSee('Reviewed by AI · Escalated to Admin')
            ->assertSee('Why Escalated to Admin')
            ->assertSee('Tournament final matches always require manual admin review.')
            ->assertSee('98.0% Confidence')
            ->assertSee('Player A (alpha_player)');
    }

    private function configureAiSettings(
        bool $enabled = true,
        string $mode = 'shadow',
        string $minConfidence = '0.95',
        string $maxPrizeCap = '50.00',
        int $windowMinutes = 10,
    ): void {
        app(SystemSettings::class)->save($this->admin, [
            'ai.disputes.enabled' => $enabled ? 'true' : 'false',
            'ai.disputes.mode' => $mode,
            'ai.disputes.min_confidence' => $minConfidence,
            'ai.disputes.max_prize_cap' => $maxPrizeCap,
            'ai.disputes.evidence_window_minutes' => (string) $windowMinutes,
            'ai.disputes.max_runs_per_dispute' => '5',
        ]);
    }

    /**
     * @param  list<string>  $findings
     * @param  list<string>  $redFlags
     * @param  list<string>  $flaggedPlayers
     * @param  array<string, string>  $playerFeedback
     */
    private function fakeGeminiResponse(
        string $suggested,
        float $confidence,
        string $summary,
        array $findings,
        array $redFlags,
        array $flaggedPlayers = [],
        array $playerFeedback = [],
    ): void {
        $payload = [
            'suggested_resolution' => $suggested,
            'confidence' => $confidence,
            'summary' => $summary,
            'evidence_findings' => $findings,
            'red_flags' => $redFlags,
        ];
        if ($flaggedPlayers !== []) {
            $payload['flagged_players'] = $flaggedPlayers;
        }
        if ($playerFeedback !== []) {
            $payload['player_feedback'] = $playerFeedback;
        }

        Http::swap(new Factory);
        Http::fake([
            '*' => Http::response([
                'candidates' => [
                    [
                        'content' => [
                            'parts' => [
                                [
                                    'text' => json_encode($payload, JSON_THROW_ON_ERROR),
                                ],
                            ],
                        ],
                    ],
                ],
            ], 200),
        ]);
    }

    private function runAnalysisJob(int $disputeId): void
    {
        (new AnalyzeDisputeWithAiJob($disputeId))->handle(
            app(AiDisputeSettings::class),
            app(GeminiDisputeAnalyzer::class),
            app(EvaluateAiDisputeAutoResolveAction::class),
        );
    }

    private function uploadBothEvidence(MatchDispute $dispute): void
    {
        app(SubmitEvidenceAction::class)->execute(
            $dispute,
            $this->playerA->id,
            UploadedFile::fake()->create('a.jpg', 50, 'image/jpeg'),
            'Player A evidence upload.'
        );
        app(SubmitEvidenceAction::class)->execute(
            $dispute,
            $this->playerB->id,
            UploadedFile::fake()->create('b.jpg', 50, 'image/jpeg'),
            'Player B evidence upload.'
        );
    }

    /**
     * @return array{tournament: Tournament, match: GameMatch, dispute: MatchDispute, regA: TournamentRegistration, regB: TournamentRegistration}
     */
    private function createDisputedMatch(
        int $maxParticipants = 8,
        int $roundNumber = 1,
        int $totalRounds = 3,
        string $entryFee = '5.00',
        string $prizePool = '25.00',
    ): array {
        $tournament = Tournament::query()->create([
            'uuid' => Str::uuid()->toString(),
            'workflow_version' => 1,
            'game_id' => $this->game->id,
            'competition_type' => CompetitionType::TOURNAMENT,
            'name' => 'AI Dispute Cup '.Str::random(4),
            'slug' => 'ai-dispute-cup-'.Str::lower(Str::random(6)),
            'status' => TournamentStatus::ONGOING,
            'entry_fee' => $entryFee,
            'prize_pool' => $prizePool,
            'max_participants' => $maxParticipants,
            'min_participants' => 2,
            'start_at' => now()->subHour(),
            'created_by' => $this->admin->id,
        ]);

        $regA = $tournament->registrations()->create([
            'uuid' => Str::uuid()->toString(),
            'user_id' => $this->playerA->id,
            'status' => 'confirmed',
            'payment_status' => 'paid',
            'registered_at' => now()->subHours(2),
        ]);
        $regB = $tournament->registrations()->create([
            'uuid' => Str::uuid()->toString(),
            'user_id' => $this->playerB->id,
            'status' => 'confirmed',
            'payment_status' => 'paid',
            'registered_at' => now()->subHours(2),
        ]);

        $bracket = Bracket::query()->create([
            'tournament_id' => $tournament->id,
            'generated_at' => now()->subHour(),
            'created_at' => now()->subHour(),
        ]);

        $targetRound = null;
        $subsequentRounds = [];
        for ($r = 1; $r <= $totalRounds; $r++) {
            $round = Round::query()->create([
                'bracket_id' => $bracket->id,
                'round_number' => $r,
                'created_at' => now()->subHour(),
            ]);
            if ($r === $roundNumber) {
                $targetRound = $round;
            } elseif ($r > $roundNumber) {
                $subsequentRounds[] = $round;
            }
        }

        $match = GameMatch::query()->create([
            'uuid' => Str::uuid()->toString(),
            'tournament_id' => $tournament->id,
            'round_id' => $targetRound->id,
            'player_a_registration_id' => $regA->id,
            'player_b_registration_id' => $regB->id,
            'status' => MatchStatus::DISPUTED,
            'started_at' => now()->subMinutes(30),
        ]);

        foreach ($subsequentRounds as $futureRound) {
            GameMatch::query()->create([
                'uuid' => Str::uuid()->toString(),
                'tournament_id' => $tournament->id,
                'round_id' => $futureRound->id,
                'status' => MatchStatus::PENDING,
            ]);
        }

        $dispute = MatchDispute::query()->create([
            'uuid' => Str::uuid()->toString(),
            'match_id' => $match->id,
            'opened_by' => $this->playerA->id,
            'status' => DisputeStatus::OPEN,
            'reason' => 'Opponent reported the wrong winner.',
        ]);

        return [
            'tournament' => $tournament,
            'match' => $match,
            'dispute' => $dispute,
            'regA' => $regA,
            'regB' => $regB,
        ];
    }
}
