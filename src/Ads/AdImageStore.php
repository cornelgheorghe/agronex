<?php

namespace App\Ads;

use App\Service\PhotoException;
use App\Service\PhotoStore;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * Banner images, under var/data/uploads/ads/ (outside the public folder; served by
 * AdController::image()). JPEG, PNG, GIF (also animated) or WebP, at most 1 MB, in the
 * proportions of the format. JPEG metadata is cut out.
 */
class AdImageStore
{
    private const TYPES = [\IMAGETYPE_JPEG => 'jpg', \IMAGETYPE_PNG => 'png', \IMAGETYPE_GIF => 'gif', \IMAGETYPE_WEBP => 'webp'];
    public const MIME = ['jpg' => 'image/jpeg', 'png' => 'image/png', 'gif' => 'image/gif', 'webp' => 'image/webp'];

    public function __construct(#[Autowire('%kernel.project_dir%/var/data/uploads/ads')] private string $dir)
    {
    }

    /**
     * @param array{0: int, 1: int}|null $size the format (AdFormats::SLOTS), null for native
     *
     * @return array{file: string, w: int, h: int}
     *
     * @throws PhotoException with a message for the form
     */
    public function store(UploadedFile $upload, ?array $size, string $what): array
    {
        if (!$upload->isValid()) {
            throw new PhotoException(sprintf('%s nu s-a putut încărca%s.', $what, in_array($upload->getError(), [\UPLOAD_ERR_INI_SIZE, \UPLOAD_ERR_FORM_SIZE], true) ? ': fișierul este prea mare' : ''));
        }
        if ($upload->getSize() > AdFormats::MAX_BYTES) {
            throw new PhotoException(sprintf('%s are peste 1 MB. Cere clientului o variantă mai ușoară (de obicei sub 200 KB).', $what));
        }
        $info = @getimagesize($upload->getPathname());
        if ($info === false || !isset(self::TYPES[$info[2]])) {
            throw new PhotoException(sprintf('%s trebuie să fie JPG, PNG, GIF sau WebP.', $what));
        }
        [$w, $h] = $info;
        if (!AdFormats::fits($size, $w, $h)) {
            throw new PhotoException(sprintf('%s are %d × %d px; formatul cere %s (sau dublul, pentru ecrane clare).', $what, $w, $h, AdFormats::sizeLabel($size)));
        }
        $ext = self::TYPES[$info[2]];
        $data = (string) file_get_contents($upload->getPathname());
        if ($ext === 'jpg') {
            $data = PhotoStore::stripMetadata($data) ?? throw new PhotoException(sprintf('%s pare deteriorată.', $what));
        }
        $file = bin2hex(random_bytes(16)).'.'.$ext;
        if (!is_dir($this->dir) && !@mkdir($this->dir, 0775, true) && !is_dir($this->dir)) {
            throw new \RuntimeException('Cannot create the ads folder.');
        }
        if (file_put_contents($this->dir.'/'.$file, $data, \LOCK_EX) === false) {
            throw new \RuntimeException('Cannot write an ad image.');
        }

        return ['file' => $file, 'w' => $w, 'h' => $h];
    }

    public function path(string $file): ?string
    {
        return self::valid($file) && is_file($this->dir.'/'.$file) ? $this->dir.'/'.$file : null;
    }

    public function delete(?string $file): void
    {
        if ($file !== null && self::valid($file)) {
            @unlink($this->dir.'/'.$file);
        }
    }

    public static function valid(string $file): bool
    {
        return (bool) preg_match('/^[a-f0-9]{32}\.(jpg|png|gif|webp)$/', $file);
    }
}
