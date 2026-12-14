<?php

namespace App\Filament\Actions;

use App\Actions\Setup\SetupWorkbook;
use App\Support\DemoDataset;
use Filament\Actions\Action;
use Filament\Actions\Contracts\HasActions;
use Filament\Forms\Components\FileUpload;
use Filament\Notifications\Notification;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Support\Icons\Heroicon;
use Illuminate\Validation\ValidationException;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ImportSetupAction
{
    public static function make(?string $sheet = null): Action
    {
        return Action::make('importSetupWorkbook')
            ->label('Import Excel')
            ->icon(Heroicon::OutlinedArrowUpTray)
            ->authorize(fn (): bool => ! DemoDataset::active() && (auth()->user()?->isAdmin() ?? false))
            ->modalDescription($sheet === null
                ? 'Gunakan templat .xlsx dan pilih tab data di bahagian bawah Excel. Isi helaian yang diperlukan sahaja.'
                : "Gunakan tab {$sheet} dalam templat .xlsx. Rekod sedia ada dikekalkan.")
            ->modalSubmitActionLabel('Import')
            ->schema([
                FileUpload::make('workbook')
                    ->label('Fail Excel')
                    ->acceptedFileTypes(['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'])
                    ->maxSize(5120)
                    ->storeFiles(false)
                    ->required(),
            ])
            ->extraModalFooterActions([
                Action::make('downloadTemplate')
                    ->label('Muat turun templat')
                    ->color('gray')
                    ->action(fn (SetupWorkbook $importer): StreamedResponse => response()->streamDownload(
                        fn () => $importer->writeTemplate('php://output', $sheet),
                        ($sheet === null ? 'Templat UIS Jalur' : 'Templat '.$sheet).'.xlsx',
                    )),
            ])
            ->action(function (array $data, SetupWorkbook $importer, Component&HasActions&HasSchemas $livewire) use ($sheet): void {
                abort_unless(! DemoDataset::active() && auth()->user()?->isAdmin(), 403);

                $file = $data['workbook'];
                if (! $file instanceof TemporaryUploadedFile) {
                    throw ValidationException::withMessages(['workbook' => 'Fail Excel diperlukan.']);
                }

                $path = $file->getRealPath();

                try {
                    $result = $importer->import($path, $sheet);
                } catch (ValidationException $exception) {
                    // Filament prefixes the mounted action field state paths.
                    $schemaName = $livewire->getMountedActionSchemaName();
                    $statePath = $schemaName === null ? null : $livewire->getSchema($schemaName)?->getStatePath();
                    $field = $statePath === null ? 'workbook' : $statePath.'.workbook';
                    throw ValidationException::withMessages([$field => $exception->validator->errors()->first()]);
                }

                Notification::make()
                    ->success()
                    ->title('Import Excel selesai')
                    ->body("Rekod baharu: {$result['added']}. Rekod sedia ada: {$result['existing']}.")
                    ->send();

                $livewire->dispatch('refresh-sidebar');
            });
    }
}
