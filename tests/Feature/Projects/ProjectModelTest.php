<?php

namespace Tests\Feature\Projects;

use App\Models\Counterparty;
use App\Models\Project;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ProjectModelTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function factoryでprojectを作成しbusiness_unitとcounterpartyを参照できる(): void
    {
        $user = $this->user();
        $unit = $user->createBusinessUnitWithDefaults(['name' => 'プロジェクトテスト事業体']);
        $counterparty = Counterparty::factory()->create([
            'business_unit_id' => $unit->id,
            'name' => '発注元A',
        ]);

        $project = Project::factory()->create([
            'business_unit_id' => $unit->id,
            'counterparty_id' => $counterparty->id,
            'name' => '案件X',
        ]);

        $this->assertTrue($project->businessUnit->is($unit));
        $this->assertTrue($project->counterparty->is($counterparty));
        $this->assertTrue($unit->projects->contains($project));
        $this->assertTrue($counterparty->projects->contains($project));
    }

    #[Test]
    public function resolve_business_unitで親のbusiness_unitを取得できる(): void
    {
        $user = $this->user();
        $unit = $user->createBusinessUnitWithDefaults(['name' => 'resolveテスト事業体']);
        $counterparty = Counterparty::factory()->create(['business_unit_id' => $unit->id]);

        $project = Project::factory()->create([
            'business_unit_id' => $unit->id,
            'counterparty_id' => $counterparty->id,
        ]);

        $this->assertTrue($project->resolveBusinessUnit()->is($unit));
    }

    #[Test]
    public function 同じbusiness_unit内では同じ名前のprojectを重複登録できない(): void
    {
        $user = $this->user();
        $unit = $user->createBusinessUnitWithDefaults(['name' => 'unique制約テスト事業体']);
        $counterparty = Counterparty::factory()->create(['business_unit_id' => $unit->id]);

        Project::factory()->create([
            'business_unit_id' => $unit->id,
            'counterparty_id' => $counterparty->id,
            'name' => '重複案件',
        ]);

        $this->expectException(QueryException::class);

        Project::factory()->create([
            'business_unit_id' => $unit->id,
            'counterparty_id' => $counterparty->id,
            'name' => '重複案件',
        ]);
    }

    #[Test]
    public function business_unitが異なれば同じ名前のprojectを登録できる(): void
    {
        $user1 = $this->user();
        $user2 = $this->user();
        $unit1 = $user1->createBusinessUnitWithDefaults(['name' => '事業体1']);
        $unit2 = $user2->createBusinessUnitWithDefaults(['name' => '事業体2']);
        $cp1 = Counterparty::factory()->create(['business_unit_id' => $unit1->id]);
        $cp2 = Counterparty::factory()->create(['business_unit_id' => $unit2->id]);

        Project::factory()->create([
            'business_unit_id' => $unit1->id,
            'counterparty_id' => $cp1->id,
            'name' => '共通案件名',
        ]);

        $project2 = Project::factory()->create([
            'business_unit_id' => $unit2->id,
            'counterparty_id' => $cp2->id,
            'name' => '共通案件名',
        ]);

        $this->assertDatabaseCount('projects', 2);
        $this->assertTrue($project2->businessUnit->is($unit2));
    }

    #[Test]
    #[Group('mysql')]
    public function projectsのfk定義でbusiness_unit_idはcascade_counterparty_idはrestrictである(): void
    {
        // BusinessUnit の物理削除はモデル側で禁止されており、動作としての cascade は
        // (かつ counterparty 側の RESTRICT と干渉するため) 事実上到達不可能。
        // migration が意図した削除ルールが正しく張られていることをスキーマで担保する。
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('information_schema は MySQL 依存のためスキップ');
        }

        $rules = DB::table('information_schema.REFERENTIAL_CONSTRAINTS')
            ->select(['CONSTRAINT_NAME', 'DELETE_RULE'])
            ->where('CONSTRAINT_SCHEMA', DB::getDatabaseName())
            ->where('TABLE_NAME', 'projects')
            ->get()
            ->keyBy('CONSTRAINT_NAME');

        $this->assertSame('CASCADE', $rules['projects_business_unit_id_foreign']->DELETE_RULE);
        $this->assertSame('RESTRICT', $rules['projects_counterparty_id_foreign']->DELETE_RULE);
    }

    #[Test]
    #[Group('mysql')]
    public function projectから参照中のcounterpartyはrestrict_on_deleteで削除できない(): void
    {
        $user = $this->user();
        $unit = $user->createBusinessUnitWithDefaults(['name' => 'restrict削除テスト事業体']);
        $counterparty = Counterparty::factory()->create(['business_unit_id' => $unit->id]);
        Project::factory()->create([
            'business_unit_id' => $unit->id,
            'counterparty_id' => $counterparty->id,
        ]);

        $this->expectException(QueryException::class);

        $counterparty->delete();
    }

    private function user(): User
    {
        return User::factory()->create();
    }
}
