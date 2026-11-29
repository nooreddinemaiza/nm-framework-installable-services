<?php

declare(strict_types=1);

namespace NM\Services\Quotes\Quotes;

use Core\Filesystem\FileInterface;
use Core\Http\UploadedFile;
use InvalidArgumentException;
use NM\Services\Quotes\Models\QuoteRequestAttachment;
use RuntimeException;
use Throwable;

final class QuoteAttachmentService
{
    private const MAX_FILES = 5;
    private const MAX_SIZE = 10485760;
    private const MIME_EXTENSIONS = [
        'application/pdf' => 'pdf',
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
    ];

    public function __construct(private readonly FileInterface $files)
    {
        $this->files->setPath('quotes-private-files', 'storage/files/quotes/private');
    }

    /**
     * @param array<mixed>|UploadedFile|null $uploads
     * @return list<UploadedFile>
     */
    public function validateUploads(mixed $uploads): array
    {
        if ($uploads === null) {
            return [];
        }
        $uploads = $uploads instanceof UploadedFile ? [$uploads] : $uploads;
        if (!is_array($uploads)) {
            throw new InvalidArgumentException('Le formulaire de pièces jointes est invalide.');
        }

        $valid = [];
        foreach ($uploads as $upload) {
            if (!$upload instanceof UploadedFile) {
                throw new InvalidArgumentException('Une pièce jointe est invalide.');
            }
            if ($upload->getError() === UPLOAD_ERR_NO_FILE) {
                continue;
            }
            if (!$upload->isValid()) {
                throw new InvalidArgumentException('Une pièce jointe n’a pas pu être téléversée.');
            }
            if ($upload->getSize() < 1 || $upload->getSize() > self::MAX_SIZE) {
                throw new InvalidArgumentException('Chaque pièce jointe doit faire au maximum 10 Mo.');
            }
            if (!is_file($upload->getTmpPath()) || !is_readable($upload->getTmpPath())) {
                throw new InvalidArgumentException('Le fichier téléversé est inaccessible.');
            }
            $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($upload->getTmpPath());
            if (!is_string($mime) || !isset(self::MIME_EXTENSIONS[$mime])) {
                throw new InvalidArgumentException('Seuls les fichiers PDF, JPG et PNG sont acceptés.');
            }
            $valid[] = $upload;
        }

        if (count($valid) > self::MAX_FILES) {
            throw new InvalidArgumentException('Vous pouvez joindre au maximum 5 fichiers.');
        }
        return $valid;
    }

    /**
     * @param list<UploadedFile> $uploads Files must be validated before this call.
     * @return list<QuoteRequestAttachment>
     */
    public function storeForQuote(int $quoteId, array $uploads): array
    {
        if ($quoteId < 1) {
            throw new InvalidArgumentException('Le devis de destination est invalide.');
        }

        $stored = [];
        $records = [];
        try {
            foreach ($uploads as $upload) {
                $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($upload->getTmpPath());
                if (!is_string($mime) || !isset(self::MIME_EXTENSIONS[$mime])) {
                    throw new InvalidArgumentException('Le type réel d’une pièce jointe n’est plus valide.');
                }
                $extension = self::MIME_EXTENSIONS[$mime];
                $storagePath = 'quote-requests/' . $quoteId . '/' . bin2hex(random_bytes(16)) . '.' . $extension;
                $upload->move($this->files->getDirectoryPath('quotes-private-files') . DIRECTORY_SEPARATOR
                    . 'quote-requests' . DIRECTORY_SEPARATOR . $quoteId, basename($storagePath));
                $stored[] = $storagePath;

                $record = QuoteRequestAttachment::create([
                    'quote_id' => $quoteId,
                    'original_name' => $this->safeOriginalName($upload->getOriginalName()),
                    'storage_path' => $storagePath,
                    'mime_type' => $mime,
                    'file_size' => $upload->getSize(),
                    'created_at' => gmdate('Y-m-d H:i:s'),
                ]);
                $records[] = $record;
            }
        } catch (Throwable $exception) {
            foreach ($stored as $storagePath) {
                $this->files->delete('quotes-private-files', $storagePath);
            }
            throw $exception;
        }

        return $records;
    }

    /** @return list<QuoteRequestAttachment> */
    public function forQuote(int $quoteId): array
    {
        return QuoteRequestAttachment::query()
            ->where('quote_id', '=', $quoteId)
            ->orderBy('created_at')
            ->orderBy('id')
            ->get();
    }

    /** @param list<QuoteRequestAttachment> $attachments */
    public function deleteStoredFiles(array $attachments): void
    {
        foreach ($attachments as $attachment) {
            $path = $this->absolutePath($attachment);
            $relative = (string) $attachment->getAttribute('storage_path');
            if ($this->files->exists('quotes-private-files', $relative)
                && !$this->files->delete('quotes-private-files', $relative)) {
                throw new RuntimeException('Impossible de supprimer une pièce jointe du devis.');
            }
            if (is_file($path)) {
                throw new RuntimeException('Une pièce jointe du devis est toujours présente après sa suppression.');
            }
        }
    }

    public function find(int $id): ?QuoteRequestAttachment
    {
        return QuoteRequestAttachment::find($id);
    }

    public function absolutePath(QuoteRequestAttachment $attachment): string
    {
        $relative = (string) $attachment->getAttribute('storage_path');
        if ($relative === '' || str_contains($relative, '..') || str_starts_with($relative, '/')
            || str_contains($relative, '\\')) {
            throw new RuntimeException('Le chemin de la pièce jointe enregistrée est invalide.');
        }
        return $this->files->getPath('quotes-private-files', $relative);
    }

    private function safeOriginalName(string $name): string
    {
        $name = basename(str_replace('\\', '/', $name));
        $name = preg_replace('/[\x00-\x1F\x7F]/u', '', $name) ?? '';
        $name = trim($name);
        if ($name === '') {
            return 'piece-jointe';
        }
        return substr($name, 0, 255);
    }
}
