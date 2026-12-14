<?php

namespace App\Filament\Actions;

use App\Actions\Setup\SetupWorkbook;
use App\Models\AuditLog;
use Filament\Actions\Action;
use Filament\Support\Icons\Heroicon;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ExportSetupAction
{
    public static function make(?string $sheet = null): Action
    {
        return Action::make('exportSetupWorkbook')
            ->label('Export Excel')
            ->color('gray')
            ->icon(Heroicon::OutlinedArrowDownTray)
            ->authorize(fn (): bool => auth()->user()?->isAdmin() ?? false)
            ->action(function (SetupWorkbook $workbook) use ($sheet): StreamedResponse {
                abort_unless(auth()->user()?->isAdmin(), 403);

                AuditLog::record('setup.excel_exported', null, ['sheet' => $sheet]);

                return response()->streamDownload(
                    fn () => $workbook->writeExport('php://output', $sheet),
                    ($sheet ?? 'Data UIS Jalur').'.xlsx',
                );
            });
    }
}
