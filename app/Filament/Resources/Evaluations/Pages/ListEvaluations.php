<?php

namespace App\Filament\Resources\Evaluations\Pages;

use App\Enums\EvaluationStatus;
use App\Enums\Grade;
use App\Enums\Jalur;
use App\Filament\Resources\Evaluations\EvaluationResource;
use App\Filament\Resources\Evaluations\Widgets\EvaluationStats;
use App\Models\AuditLog;
use App\Models\Cycle;
use App\Models\Department;
use App\Models\Faculty;
use App\Reports\CycleReport;
use App\Reports\CycleReportExcel;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\Select;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ListEvaluations extends ListRecords
{
    protected static string $resource = EvaluationResource::class;

    protected function getHeaderActions(): array
    {
        return [
            self::reportAction(),
            CreateAction::make()->label('Buka penilaian seorang PYD'),
        ];
    }

    protected function getHeaderWidgets(): array
    {
        return [EvaluationStats::class];
    }

    /** HR report for one cycle as an Excel file: a summary sheet and one row per LNPT. */
    public static function reportAction(): Action
    {
        return Action::make('report')
            ->label('Muat turun laporan')
            ->icon(Heroicon::OutlinedArrowDownTray)
            ->color('gray')
            ->modalHeading('Laporan LNPT (Excel)')
            ->modalDescription('Ringkasan kitaran dan senarai PYD dengan markah. Markah yang belum diterbitkan ditanda "Sementara". Fail ini mengandungi markah kakitangan: simpan dan kongsi dengan berhati-hati.')
            ->modalSubmitActionLabel('Muat turun')
            ->schema([
                Select::make('cycle_id')
                    ->label('Kitaran')
                    ->options(fn (): array => Cycle::query()->latest('period_start')->pluck('title', 'id')->all())
                    ->default(fn (): ?int => EvaluationStats::cycle()?->id)
                    ->required(),
                Select::make('faculty_id')
                    ->label('Fakulti')
                    ->options(fn (): array => Faculty::query()->orderBy('name')->pluck('name', 'id')->all())
                    ->live()
                    ->placeholder('Semua'),
                Select::make('department_id')
                    ->label('Jabatan')
                    ->options(fn (Get $get): array => Department::query()
                        ->when($get('faculty_id'), fn ($q, $faculty) => $q->where('faculty_id', $faculty))
                        ->orderBy('name')->pluck('name', 'id')->all())
                    ->placeholder('Semua'),
                Select::make('grade')->label('Gred')->options(Grade::class)->placeholder('Semua'),
                Select::make('jalur')->label('Jalur')->options(Jalur::class)->placeholder('Semua'),
                Select::make('status')->label('Status')->options(EvaluationStatus::class)->placeholder('Semua'),
            ])
            ->action(function (array $data): StreamedResponse {
                $cycle = Cycle::findOrFail($data['cycle_id']);
                $filters = collect($data)->except('cycle_id')
                    ->map(fn ($value) => $value instanceof \BackedEnum ? $value->value : $value)
                    ->filter()
                    ->all();

                $report = CycleReport::build($cycle, $filters);
                $path = tempnam(sys_get_temp_dir(), 'lnpt').'.xlsx';
                CycleReportExcel::write($report, $path, auth()->user());

                AuditLog::record('report.exported', $cycle, ['filters' => $filters, 'rows' => $report->rows->count()]);

                $name = 'Laporan-LNPT-'.Str::slug($cycle->title).'-'.now()->format('Ymd').'.xlsx';

                return response()->streamDownload(function () use ($path) {
                    readfile($path);
                    @unlink($path);
                }, $name, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
            });
    }
}
