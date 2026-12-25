<?php

namespace App\Core1\Hotel;

use App\Exceptions\RuleViolation;
use App\Support\Audit\AuditTrail;
use App\Support\Files\UploadStore;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

final class RoomTypePhotos
{
    public const LIMIT = 8;

    public function __construct(private UploadStore $uploads, private AuditTrail $audit) {}

    /**
     * @param list<array<string, mixed>> $types
     * @return array<array-key, array<string, mixed>>
     */
    public function forTypes(array $types): array
    {
        $rows = [];
        foreach (DB::table('site_photos')->where('owner_type', 'room_type')->whereIn('owner_id', array_column($types, 'type_id'))
            ->orderBy('sort_order')->orderBy('created_at')->orderBy('photo_id')->get(['owner_id', 'photo_id', 'file', 'caption']) as $row) {
            $rows[$row->owner_id][] = $row;
        }
        $result = [];
        foreach ($types as $type) {
            $list = array_map(static function (\stdClass $row): array {
                $sample = str_starts_with($row->file, 'asset:');

                return [
                    'id' => $row->photo_id,
                    'caption' => $row->caption,
                    'sample' => $sample,
                    'url' => $sample ? '/assets/site/photos/'.rawurlencode(substr($row->file, 6))
                        : '/booking/photo.php?f='.rawurlencode($row->file),
                ];
            }, $rows[$type['type_id']] ?? []);
            $name = mb_strtolower($type['name'].' '.$type['code']);
            $sample = match (true) {
                str_contains($name, 'suite') => 'suite',
                str_contains($name, 'deluxe'), str_contains($name, 'family') => 'deluxe',
                default => 'standard',
            };
            $result[$type['type_id']] = [
                'photos' => $list,
                'cover' => $list[0]['url'] ?? '/assets/site/photos/room-'.$sample.'-1.jpg',
            ];
        }

        return $result;
    }

    /** @return array<int, array{id: string, caption: ?string, sample: bool, url: string}> */
    public function forOwner(string $ownerType, string $ownerId): array
    {
        return DB::table('site_photos')
            ->where('owner_type', $ownerType)
            ->where('owner_id', $ownerId)
            ->orderBy('sort_order')
            ->orderBy('created_at')
            ->orderBy('photo_id')
            ->get(['photo_id', 'file', 'caption'])
            ->map(static function (object $row): array {
                $sample = str_starts_with($row->file, 'asset:');

                return [
                    'id' => $row->photo_id,
                    'caption' => $row->caption,
                    'sample' => $sample,
                    'url' => $sample ? '/assets/site/photos/'.rawurlencode(substr($row->file, 6))
                        : '/booking/photo.php?f='.rawurlencode($row->file),
                ];
            })
            ->all();
    }

    public function upload(string $type, UploadedFile $file, ?string $caption, string $actor): void
    {
        $this->uploadFor('room_type', $type, $file, $caption, $actor, fn () => $this->lockType($type));
    }

    public function uploadFor(string $ownerType, string $ownerId, UploadedFile $file, ?string $caption, string $actor, ?callable $beforeInsert = null): void
    {
        $disk = Storage::disk('private_files');
        $relative = $this->uploads->store($file, 'site', ['jpg', 'jpeg', 'png'], 8 * 1048576);
        $target = preg_replace('/\.(png|jpe?g)$/', '.jpg', $relative);
        $temp = $target.'.tmp';

        try {
            $this->encodeJpeg($disk->path($relative), $disk->path($temp));
            if (! @rename($disk->path($temp), $disk->path($target))) {
                throw new RuleViolation(__('Could not save the photo. Please try again.'));
            }
            if ($target !== $relative) {
                $this->deleteFiles([$relative]);
            }
            DB::transaction(function () use ($ownerType, $ownerId, $target, $caption, $actor, $beforeInsert): void {
                if ($beforeInsert !== null) {
                    $beforeInsert();
                }
                $photos = DB::table('site_photos')->where('owner_type', $ownerType)->where('owner_id', $ownerId);
                if ((clone $photos)->count() >= self::LIMIT) {
                    throw new RuleViolation(__('Up to :value1 photos each. Remove one first.', ['value1' => self::LIMIT]));
                }
                $position = (int) $photos->max('sort_order') + 1;
                DB::table('site_photos')->insert([
                    'photo_id' => (string) Str::uuid(), 'owner_type' => $ownerType, 'owner_id' => $ownerId,
                    'file' => $target, 'caption' => $caption ?: null, 'sort_order' => $position, 'created_by' => $actor,
                ]);
            });
        } catch (Throwable $error) {
            $this->deleteFiles(array_unique([$relative, $target, $temp]));
            throw $error;
        }
        $this->audit->log('site.photo.upload', ['owner' => $ownerType.':'.$ownerId]);
    }

    public function first(string $type, string $photo): void
    {
        $this->firstFor('room_type', $type, $photo, fn () => $this->lockType($type));
    }

    public function firstFor(string $ownerType, string $ownerId, string $photo, ?callable $beforeUpdate = null): void
    {
        DB::transaction(function () use ($ownerType, $ownerId, $photo, $beforeUpdate): void {
            if ($beforeUpdate !== null) {
                $beforeUpdate();
            }
            $photos = DB::table('site_photos')->where('owner_type', $ownerType)->where('owner_id', $ownerId);
            if (! (clone $photos)->where('photo_id', $photo)->exists()) {
                throw new RuleViolation(__('Photo not found.'));
            }
            $photos->increment('sort_order');
            $photos->where('photo_id', $photo)->update(['sort_order' => 0]);
        });
    }

    public function remove(string $type, string $photo): void
    {
        $this->removeFor('room_type', $type, $photo, fn () => $this->lockType($type));
    }

    public function removeFor(string $ownerType, string $ownerId, string $photo, ?callable $beforeDelete = null): void
    {
        DB::transaction(function () use ($ownerType, $ownerId, $photo, $beforeDelete): void {
            if ($beforeDelete !== null) {
                $beforeDelete();
            }
            $photos = DB::table('site_photos')->where('owner_type', $ownerType)->where('owner_id', $ownerId)->where('photo_id', $photo);
            $file = $photos->value('file');
            if ($file === null) {
                throw new RuleViolation(__('Photo not found.'));
            }
            $photos->delete();
            if (preg_match('~^site/\d{4}/[a-f0-9]{32}\.jpg$~', $file)) {
                DB::afterCommit(function () use ($file): void {
                    if (! DB::table('site_photos')->where('file', $file)->exists()) {
                        $this->deleteFiles([$file]);
                    }
                });
            }
        });
        $this->audit->log('site.photo.delete', ['owner' => $ownerType.':'.$ownerId]);
    }

    /** @param array<int, mixed> $files */
    private function deleteFiles(array $files): void
    {
        try {
            Storage::disk('private_files')->delete($files);
        } catch (Throwable $error) {
            report($error);
        }
    }

    private function lockType(string $type): void
    {
        if (! DB::table('hotel_room_types')->where('type_id', $type)->lockForUpdate()->first(['type_id'])) {
            throw new RuleViolation(__('Room type not found.'));
        }
    }

    private function encodeJpeg(string $source, string $target): void
    {
        $size = @getimagesize($source);
        if (! $size || $size[0] < 800 || $size[1] < 500) {
            throw new RuleViolation(__('Use a JPG or PNG photo at least 800 by 500 pixels, so it looks sharp on the website.'));
        }
        $image = $size[2] === IMAGETYPE_PNG ? imagecreatefrompng($source) : imagecreatefromjpeg($source);
        if (! $image) {
            throw new RuleViolation(__('That image could not be read. Please upload a JPG or PNG photo.'));
        }

        if (imagesx($image) > 1800) {
            $scaled = imagescale($image, 1800);
            if (! $scaled) {
                throw new RuleViolation(__('Could not resize the photo. Please try another file.'));
            }
            $image = $scaled;
        }
        imageinterlace($image, true);
        if (! @imagejpeg($image, $target, 82)) {
            throw new RuleViolation(__('Could not save the photo. Please try again.'));
        }
    }
}
