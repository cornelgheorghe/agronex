<?php

namespace App\Service;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * Photos of posts, as JPEG files under var/data/uploads/posts/ (outside the public folder;
 * served by PostController::photo()).
 *
 * The browser makes them small before sending (public/app.js: at most 1600 px, plus a 480 px
 * thumbnail), so the server needs no image library. Here a file is accepted only if it really
 * is a JPEG of sensible size, and its metadata is cut out (EXIF, XMP, IPTC, comments): camera
 * photos carry the GPS position of where they were taken, often the farm or the house.
 */
class PhotoStore
{
    public const MAX_BYTES = 8 * 1024 * 1024;
    private const MAX_SIDE = 8000;
    private const MIN_SIDE = 100;
    private const THUMB_MAX_SIDE = 800;

    public function __construct(#[Autowire('%kernel.project_dir%/var/data/uploads/posts')] private string $dir)
    {
    }

    /**
     * Stores a photo (and its thumbnail, when the browser made a good one) under a new random name.
     *
     * @throws PhotoException with a message for the visitor
     */
    public function store(UploadedFile $file, ?UploadedFile $thumb = null): string
    {
        $data = $this->read($file);
        $name = bin2hex(random_bytes(16));
        $this->write($name, $data);

        $thumbData = null;
        if ($thumb !== null) {
            try {
                $thumbData = $this->read($thumb, self::THUMB_MAX_SIDE);
            } catch (PhotoException) {
                // No usable thumbnail: lists show the photo itself.
            }
        }
        if ($thumbData !== null) {
            $this->write($name.'-t', $thumbData);
        }

        return $name;
    }

    /** The file to serve, or null. $thumb falls back to the photo when there is no thumbnail. */
    public function path(string $name, bool $thumb = false): ?string
    {
        if (!preg_match('/^[a-f0-9]{32}$/', $name)) {
            return null;
        }
        if ($thumb && is_file($file = $this->file($name.'-t'))) {
            return $file;
        }

        return is_file($file = $this->file($name)) ? $file : null;
    }

    public function delete(string $name): void
    {
        if (preg_match('/^[a-f0-9]{32}$/', $name)) {
            @unlink($this->file($name));
            @unlink($this->file($name.'-t'));
        }
    }

    /**
     * Deletes the files no post uses any more (a post deleted with its account, or by the cleanup).
     *
     * @param list<string> $keep
     */
    public function deleteUnused(array $keep): int
    {
        if (!is_dir($this->dir)) {
            return 0;
        }
        $keep = array_flip($keep);
        $deleted = 0;
        foreach (glob($this->dir.'/*/*.jpg') ?: [] as $path) {
            $name = substr(basename($path, '.jpg'), 0, 32);
            // Files of a post being written right now are younger than an hour: leave them.
            if (!isset($keep[$name]) && filemtime($path) < time() - 3600 && @unlink($path)) {
                ++$deleted;
            }
        }

        return $deleted;
    }

    /**
     * Strips metadata from a JPEG: keeps the image data, JFIF (APP0), the colour profile (APP2)
     * and Adobe's colour marker (APP14); drops EXIF and XMP (APP1), IPTC (APP13), comments and
     * the other application segments. Null when the bytes are not a well-formed JPEG.
     */
    public static function stripMetadata(string $jpeg): ?string
    {
        $len = strlen($jpeg);
        if ($len < 4 || substr($jpeg, 0, 2) !== "\xFF\xD8") {
            return null;
        }
        $out = "\xFF\xD8";
        $i = 2;
        while ($i + 4 <= $len) {
            if ($jpeg[$i] !== "\xFF") {
                return null;
            }
            $marker = ord($jpeg[$i + 1]);
            if ($marker === 0xFF) { // fill byte
                ++$i;
                continue;
            }
            if ($marker === 0xD8 || $marker === 0x01 || ($marker >= 0xD0 && $marker <= 0xD7)) {
                $out .= substr($jpeg, $i, 2);
                $i += 2;
                continue;
            }
            if ($marker === 0xD9) {
                return $out."\xFF\xD9";
            }
            $size = (ord($jpeg[$i + 2]) << 8) | ord($jpeg[$i + 3]);
            if ($size < 2 || $i + 2 + $size > $len) {
                return null;
            }
            if ($marker === 0xDA) { // start of scan: the rest is image data
                return $out.substr($jpeg, $i);
            }
            $drop = $marker === 0xFE || ($marker >= 0xE1 && $marker <= 0xEF && $marker !== 0xE2 && $marker !== 0xEE);
            if (!$drop) {
                $out .= substr($jpeg, $i, 2 + $size);
            }
            $i += 2 + $size;
        }

        return null;
    }

    /** @throws PhotoException */
    private function read(UploadedFile $file, int $maxSide = self::MAX_SIDE): string
    {
        if (!$file->isValid()) {
            throw new PhotoException(match ($file->getError()) {
                \UPLOAD_ERR_INI_SIZE, \UPLOAD_ERR_FORM_SIZE => 'O poză este prea mare. Încearcă o poză mai mică.',
                \UPLOAD_ERR_PARTIAL => 'O poză nu s-a încărcat complet. Încearcă din nou.',
                default => 'O poză nu a putut fi încărcată. Încearcă din nou.',
            });
        }
        if ($file->getSize() > self::MAX_BYTES) {
            throw new PhotoException('O poză este prea mare (cel mult 8 MB).');
        }
        $info = @getimagesize($file->getPathname());
        if ($info === false || $info[2] !== \IMAGETYPE_JPEG) {
            throw new PhotoException('Pozele trebuie să fie JPG. Din telefon, alege poza din galerie sau fă una cu camera.');
        }
        [$w, $h] = $info;
        if (min($w, $h) < self::MIN_SIDE || max($w, $h) > $maxSide) {
            throw new PhotoException('O poză are dimensiuni neobișnuite (prea mică sau prea mare).');
        }
        $data = self::stripMetadata((string) file_get_contents($file->getPathname()));
        if ($data === null) {
            throw new PhotoException('O poză pare deteriorată. Încearcă altă poză.');
        }

        return $data;
    }

    private function write(string $name, string $data): void
    {
        $file = $this->file($name);
        if (!is_dir(dirname($file)) && !@mkdir(dirname($file), 0775, true) && !is_dir(dirname($file))) {
            throw new \RuntimeException('Cannot create the photo folder.');
        }
        if (file_put_contents($file, $data, \LOCK_EX) === false) {
            throw new \RuntimeException('Cannot write a photo.');
        }
    }

    private function file(string $name): string
    {
        return $this->dir.'/'.substr($name, 0, 2).'/'.$name.'.jpg';
    }
}
