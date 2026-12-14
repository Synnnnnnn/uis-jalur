<?php

namespace App\Filament\Actions;

use App\Actions\Setup\SetupWorkbook;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Illuminate\Validation\ValidationException;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ImportSetupAction
{
    public static function make(): Action
    {
        return Action::make('importSetupWorkbook')
            ->label('Import data Excel')
            ->icon(Heroicon::OutlinedArrowUpTray)
            ->authorize(fn (): bool => auth()->user()?->isAdmin() ?? false)
            ->modalDescription('Gunakan templat .xlsx. Isi helaian yang diperlukan sahaja. Import hanya menambah rekod baharu.')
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
                        fn () => $importer->writeTemplate('php://output'),
                        'Templat UIS Jalur.xlsx',
                    )),
            ])
            ->action(function (array $data, SetupWorkbook $importer, Component $livewire): void {
                abort_unless(auth()->user()?->isAdmin(), 403);

                $file = $data['workbook'];
                if (! $file instanceof TemporaryUploadedFile) {
                    throw ValidationException::withMessages(['workbook' => 'Fail Excel diperlukan.']);
                }

                $path = $file->getRealPath();
                if ($path === false) {
                    throw ValidationException::withMessages(['workbook' => 'Fail sementara tidak dapat dibaca.']);
                }

                try {
                    $result = $importer->import($path);
                } catch (ValidationException $exception) {
                    // Filament prefixes the mounted action field state paths.
                    $field = $livewire->getSchema($livewire->getMountedActionSchemaName())?->getStatePath().'.workbook';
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
