<?php

use App\Actions\Evaluations\OpenEvaluation;
use App\Actions\Evaluations\PublishEvaluation;
use App\Enums\CycleStatus;
use App\Enums\EvaluationStatus;
use App\Enums\Grade;
use App\Enums\Jalur;
use App\Enums\ReviewStage;
use App\Filament\Resources\Evaluations\Pages\ListEvaluations;
use App\Filament\Resources\Evaluations\Widgets\EvaluationStats;
use App\Models\AuditLog;
use App\Models\Component;
use App\Models\Cycle;
use App\Models\Faculty;
use App\Models\Record;
use App\Models\User;
use App\Reports\CycleReport;
use App\Reports\CycleReportExcel;
use Database\Seeders\ComponentSeeder;
use Filament\Actions\Testing\TestAction;
use Livewire\Livewire;
use Tests\Support\ReviewFixtures;

/*
| HR report: one row per LNPT, frozen marks once published, provisional marks after PP2,
| summary figures from published marks only, and an Excel download from the Penilaian list.
*/

beforeEach(function () {
    $this->seed(ComponentSeeder::class);

    $this->cycle = Cycle::create([
        'title' => 'LNPT 2026',
        'scheme' => ComponentSeeder::SCHEME,
        'period_start' => '2026-01-01',
        'period_end' => '2026-12-31',
        'status' => CycleStatus::Open,
        'settings' => ['combine_confirmed' => true, 'rules_confirmed' => true],
    ]);

    $this->faculty = Faculty::create(['code' => 'S4', 'name' => 'FMKK']);
    $this->other = Faculty::create(['code' => 'S9', 'name' => 'Fakulti lain']);
    $this->pp1 = User::factory()->create(['grade' => null]);
    $this->pp2 = User::factory()->create(['grade' => null]);
    $this->hr = User::factory()->hr()->create();

    $make = function (string $name, Faculty $faculty) {
        $pyd = User::factory()->create(['name' => $name, 'grade' => Grade::DK45, 'faculty_id' => $faculty->id]);
        $evaluation = app(OpenEvaluation::class)->open($this->cycle, $pyd, $this->pp1, $this->pp2);
        $evaluation->update(['jalur' => Jalur::J1, 'teaching_target' => 30, 'status' => EvaluationStatus::Submitted]);

        foreach ([['I-A', ['hours' => 30]], ['J1-A', []]] as [$code, $data]) {
            Record::create([
                'evaluation_id' => $evaluation->id,
                'component_id' => Component::where('code', $code)->value('id'),
                'title' => "Rekod {$code}",
                'data' => $data,
                'evidence' => 'Bukti',
            ]);
        }

        return $evaluation;
    };

    // Published, finished but not published, and still a draft.
    $this->published = $make('Aminah Diterbitkan', $this->faculty);
    ReviewFixtures::complete($this->published, ReviewStage::Pp1, $this->pp1, score: 5);
    ReviewFixtures::complete($this->published, ReviewStage::Pp2, $this->pp2, score: 5);
    $this->result = app(PublishEvaluation::class)->handle($this->published->fresh(), $this->hr);

    $this->finished = $make('Badrul Selesai', $this->faculty);
    ReviewFixtures::complete($this->finished, ReviewStage::Pp1, $this->pp1, score: 3);
    ReviewFixtures::complete($this->finished, ReviewStage::Pp2, $this->pp2, score: 3);

    $this->draft = $make('Chong Draf', $this->other);
    $this->draft->update(['status' => EvaluationStatus::Draft]);
});

it('lists every LNPT with frozen, provisional or no marks', function () {
    $report = CycleReport::build($this->cycle);
    $row = fn (string $name) => $report->rows->firstWhere('name', $name);

    expect($report->rows)->toHaveCount(3)
        ->and($row('Aminah Diterbitkan')['source'])->toBe('Diterbitkan')
        ->and($row('Aminah Diterbitkan')['total'])->toBe((float) $this->result->total)
        ->and(array_sum($row('Aminah Diterbitkan')['groups']))->toEqualWithDelta((float) $this->result->teras, 0.011)
        ->and($row('Badrul Selesai')['source'])->toBe('Sementara (belum diterbitkan)')
        ->and($row('Badrul Selesai')['total'])->toBeGreaterThan(0.0)
        ->and($row('Chong Draf')['total'])->toBeNull()
        ->and($row('Aminah Diterbitkan')['jalur_code'])->toBe('J1')                    // the code...
        ->and($row('Aminah Diterbitkan')['jalur'])->toBe((float) $this->result->jalur); // ...and the mark
});

it('summarises published marks only', function () {
    $report = CycleReport::build($this->cycle);
    $stats = $report->publishedStats();

    expect($report->statusCounts())->toMatchArray(['Draf' => 1, 'Menunggu penerbitan' => 1, 'Diterbitkan' => 1])
        ->and($stats['count'])->toBe(1)
        ->and($stats['average'])->toBe(round((float) $this->result->total, 2))
        ->and(array_sum($report->bands()))->toBe(1)
        ->and($report->averagesBy('jalur_code'))->toHaveKey('J1');
});

it('filters by faculty and describes the filter', function () {
    $report = CycleReport::build($this->cycle, ['faculty_id' => $this->other->id]);

    expect($report->rows->pluck('name')->all())->toBe(['Chong Draf'])
        ->and($report->filters)->toBe(['Fakulti' => 'Fakulti lain']);
});

it('writes an Excel file with a summary sheet and the list', function () {
    $path = tempnam(sys_get_temp_dir(), 'lnpt').'.xlsx';
    CycleReportExcel::write(CycleReport::build($this->cycle), $path, $this->hr);

    $zip = new ZipArchive;
    expect($zip->open($path))->toBeTrue();

    $xml = '';
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $xml .= $zip->getFromIndex($i);
    }
    $zip->close();
    @unlink($path);

    expect($xml)->toContain('Ringkasan')
        ->toContain('Senarai PYD')
        ->toContain('Aminah Diterbitkan')
        ->toContain('Sementara (belum diterbitkan)');
});

it('downloads the report from the Penilaian list and shows the cycle stats', function () {
    $this->actingAs($this->hr);

    Livewire::test(ListEvaluations::class)
        ->callAction(TestAction::make('report'), data: ['cycle_id' => $this->cycle->id])
        ->assertHasNoActionErrors()
        ->assertFileDownloaded('Laporan-LNPT-lnpt-2026-'.now()->format('Ymd').'.xlsx');

    expect(AuditLog::where('action', 'report.exported')->exists())->toBeTrue();

    Livewire::test(EvaluationStats::class)
        ->assertSee('Statistik LNPT 2026')
        ->assertSee('Menunggu penerbitan');
});

it('shows the lecturer their published score stats on the dashboard', function () {
    $this->actingAs($this->published->pyd)->get(route('dashboard'))
        ->assertOk()
        ->assertSee('Keputusan LNPT saya')
        ->assertSee(number_format((float) $this->result->total, 2));

    $this->actingAs($this->finished->pyd)->get(route('dashboard'))
        ->assertOk()
        ->assertDontSee('Keputusan LNPT saya');   // not published yet: no marks shown
});
