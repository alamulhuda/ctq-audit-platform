<?php

namespace Tests\Feature\Tqc;

use App\Models\Article;
use App\Models\Cell;
use App\Models\Model;
use App\Models\TqcDailyCheck;
use App\Models\TqcDefect;
use App\Models\TqcInspection;
use App\Models\User;
use App\Services\TqcCalendarSyncService;
use App\Services\TqcDashboardService;
use App\Services\TqcImportService;
use App\Support\DashboardFilters;
use Carbon\CarbonImmutable;
use Database\Seeders\MasterSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class TqcArticleMappingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(MasterSeeder::class);
    }

    public function test_import_uses_article_mapping_instead_of_the_tqc_model_name(): void
    {
        $model = Model::query()->create(['name' => 'Taekwondo Full Grain']);
        $article = Article::query()->create(['code' => 'LA0078']);
        $model->articles()->attach($article);

        $this->import([
            '20261201,A007,F1,F1-1,Taekwondo Mei Ballet,LA0078,PO-TKD-1,1,USA,Assembly,Over cementing,3',
        ]);

        $inspection = TqcInspection::query()->with(['article', 'purchaseOrder'])->sole();

        $this->assertSame('LA0078', $inspection->article?->code);
        $this->assertSame($model->id, $inspection->purchaseOrder?->model_id);
        $this->assertSame($article->id, $inspection->purchaseOrder?->article_id);
        $this->assertSame($article->id, $inspection->article_id);

        // Nama model family dari file tidak boleh membuat model baru.
        $this->assertFalse(Model::query()->where('name', 'Taekwondo Mei Ballet')->exists());

        // Impor tidak menyentuh kalender.
        $this->assertSame(0, TqcDailyCheck::query()->count());

        app(TqcCalendarSyncService::class)->sync();

        $check = TqcDailyCheck::query()->sole();
        $this->assertSame($model->id, $check->model_id);
        $this->assertSame(960, $check->qty_check);

        $summary = $this->summary($model);

        $this->assertSame(960, $summary['sample']);
        $this->assertSame(3, $summary['defect']);
    }

    public function test_two_articles_of_the_same_model_share_one_tqc_calendar_row(): void
    {
        $model = Model::query()->create(['name' => 'Taekwondo Long Chang']);
        $first = Article::query()->create(['code' => 'LB0045']);
        $second = Article::query()->create(['code' => 'LB0046']);
        $model->articles()->attach([$first->id, $second->id]);

        $this->import([
            '20261201,A007,F1,F1-1,Taekwondo Mei Ballet,LB0045,PO-TKD-2,1,USA,Assembly,Over cementing,2',
            '20261201,A007,F1,F1-1,Taekwondo Mei Ballet,LB0046,PO-TKD-3,1,USA,Assembly,Stitch skip,3',
        ]);

        $this->assertSame(2, TqcInspection::query()->count());
        $this->assertSame(0, TqcDailyCheck::query()->count());

        app(TqcCalendarSyncService::class)->sync();

        $check = TqcDailyCheck::query()->sole();

        $this->assertSame($model->id, $check->model_id);
        $this->assertSame(960, $check->qty_check);
        $this->assertSame(2, TqcInspection::query()->where('article_id', $first->id)->count()
            + TqcInspection::query()->where('article_id', $second->id)->count());

        $summary = $this->summary($model);

        $this->assertSame(960, $summary['sample']);
        $this->assertSame(5, $summary['defect']);
    }

    public function test_unmapped_article_is_stored_but_not_counted_until_mapped_and_synced(): void
    {
        $model = Model::query()->where('name', 'DURAMO SL2 M')->firstOrFail();

        $this->import([
            '20261201,A007,F1,F1-1,DURAMO SL2 M,XX999,PO-TKD-4,1,USA,Assembly,Over cementing,2',
        ]);

        $article = Article::query()->where('code', 'XX999')->sole();
        $inspection = TqcInspection::query()->sole();

        $this->assertSame($article->id, $inspection->article_id);
        $this->assertSame(0, TqcDailyCheck::query()->count());
        $this->assertSame(0, $this->summary($model)['sample']);
        $this->assertSame(0, $this->summary($model)['defect']);

        $model->articles()->attach($article);

        app(TqcCalendarSyncService::class)->sync();

        $this->assertSame(1, TqcDailyCheck::query()->count());

        $summary = $this->summary($model);

        $this->assertSame(960, $summary['sample']);
        $this->assertSame(2, $summary['defect']);
    }

    public function test_model_form_can_attach_multiple_articles(): void
    {
        $admin = User::factory()->admin()->create();

        $first = Article::query()->create(['code' => 'LA0078']);
        $second = Article::query()->create(['code' => 'LA0079']);

        $this->actingAs($admin)
            ->post('/admin/models', [
                'name' => 'TKD FULL GRAIN',
                'is_active' => true,
            ])
            ->assertRedirect();

        $model = Model::query()->where('name', 'TKD FULL GRAIN')->firstOrFail();

        $this->actingAs($admin)
            ->put("/admin/models/{$model->id}", [
                'name' => 'TKD FULL GRAIN',
                'is_active' => true,
                'article_ids' => [$first->id, $second->id],
            ])
            ->assertRedirect();

        $this->assertSame(
            ['LA0078', 'LA0079'],
            $model->articles()->orderBy('code')->pluck('code')->all(),
        );
    }

    public function test_article_resource_can_assign_and_move_a_model(): void
    {
        $admin = User::factory()->admin()->create();
        $model = Model::query()->where('name', 'GALAXY 8 M')->firstOrFail();

        $this->actingAs($admin)
            ->post('/admin/articles', [
                'code' => 'LC0099',
                'name' => 'Artikel baru',
                'model_id' => $model->id,
                'is_active' => true,
            ])
            ->assertRedirect();

        $article = Article::query()->where('code', 'LC0099')->sole();

        $this->assertSame([$model->id], $article->models()->pluck('models.id')->all());

        $other = Model::query()->where('name', 'DURAMO SL2 M')->firstOrFail();

        $this->actingAs($admin)
            ->put("/admin/articles/{$article->id}", [
                'code' => 'LC0099',
                'name' => 'Artikel baru',
                'model_id' => $other->id,
                'is_active' => true,
            ])
            ->assertRedirect();

        $this->assertSame([$other->id], $article->refresh()->models()->pluck('models.id')->all());
    }

    public function test_article_and_calendar_admin_pages_render(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->get('/admin/articles')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Admin/Master/Articles'));

        $this->actingAs($admin)
            ->get('/admin/tqc-daily-checks')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Admin/Tqc/CalendarIndex'));

        $this->actingAs($admin)
            ->get('/admin/models')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Admin/Models/Index'));
    }

    public function test_calendar_sync_action_builds_rows_from_mapped_articles(): void
    {
        $admin = User::factory()->admin()->create();

        $this->import([
            '20261201,A007,F1,F1-1,DURAMO SL2 M,ID9474,PO-TKD-5,1,USA,Assembly,Over cementing,2',
        ]);

        $this->assertSame(0, TqcDailyCheck::query()->count());

        $this->actingAs($admin)
            ->post('/admin/tqc-daily-checks/sync')
            ->assertRedirect();

        $this->assertSame(1, TqcDailyCheck::query()->count());
    }

    public function test_same_slot_with_different_articles_creates_two_inspections_and_reimport_is_idempotent(): void
    {
        $model = Model::query()->create(['name' => 'TKD DUAL']);
        $first = Article::query()->create(['code' => 'LA1000']);
        $second = Article::query()->create(['code' => 'LA1001']);
        $model->articles()->attach([$first->id, $second->id]);

        $rows = [
            '20261201,A007,F1,F1-1,TKD FAMILY,LA1000,PO-DUAL,1,USA,Assembly,Over cementing,1',
            '20261201,A007,F1,F1-1,TKD FAMILY,LA1001,PO-DUAL,1,USA,Assembly,Over cementing,2',
        ];

        $this->import($rows);

        $this->assertSame(2, TqcInspection::query()->count());
        $this->assertSame(2, TqcDefect::query()->count());
        $this->assertSame(3, (int) TqcDefect::query()->sum('qty'));

        $this->import($rows);

        $this->assertSame(2, TqcInspection::query()->count());
        $this->assertSame(2, TqcDefect::query()->count());
        $this->assertSame(3, (int) TqcDefect::query()->sum('qty'));
    }

    public function test_sync_does_not_wipe_calendar_when_no_article_is_mapped(): void
    {
        $model = Model::query()->where('name', 'DURAMO SL2 M')->firstOrFail();
        $cell = Cell::query()->where('name', 'F1-1')->firstOrFail();

        $this->import([
            '20261201,A007,F1,F1-1,DURAMO SL2 M,XX998,PO-TKD-6,1,USA,Assembly,Over cementing,2',
        ]);

        TqcDailyCheck::query()->create([
            'check_date' => '2026-12-01',
            'cell_id' => $cell->id,
            'model_id' => $model->id,
            'target_per_hour' => 120,
            'hours' => 8,
            'origin' => TqcDailyCheck::ORIGIN_FILE,
        ]);

        $result = app(TqcCalendarSyncService::class)->sync();

        $this->assertTrue($result['skipped_unmapped']);
        $this->assertSame(1, TqcDailyCheck::query()->count());
    }

    /**
     * @param  array<int, string>  $rows
     */
    private function import(array $rows): void
    {
        $path = tempnam(sys_get_temp_dir(), 'tqc').'.csv';
        file_put_contents($path, implode("\r\n", array_merge([
            'Date,Time,Building,Cell,Model,Article,PO,Seq,Destination,Category,Defect Name,Defect',
        ], $rows))."\r\n");

        app(TqcImportService::class)->import(
            $path,
            'artikel.csv',
            User::factory()->admin()->create(),
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function summary(Model $model): array
    {
        return app(TqcDashboardService::class)->summary(
            DashboardFilters::forDates(
                CarbonImmutable::parse('2026-12-01'),
                CarbonImmutable::parse('2026-12-01'),
            )->withModel($model->id),
        );
    }
}
