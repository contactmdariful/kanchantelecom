<?php

namespace App\Services\Storage;

use App\Services\Authz;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;

/**
 * Laravel-native replacement for Supabase Storage, scoped to the four
 * buckets this app's frontend actually calls (`shop-branding`,
 * `product-images`, `profile-images`, `purchase-memos`).
 *
 * BACKGROUND / WHY THIS EXISTS (found during the 2026-12-22 UI/settings
 * audit): Supabase Storage is a separate object-storage service, not part
 * of the Postgres database this migration ported table-by-table - so when
 * the rest of the app was ported to Laravel+MySQL, file storage was never
 * built at all. The frontend's four storage call sites
 * (useInvoiceBranding.ts / ShopSettings.tsx / useProductFoundation.ts /
 * useProductCoverUrls.ts / useProfile.ts / Add|EditPurchaseDialog.tsx) kept
 * calling `supabase.storage...`, which the Laravel dual-mode shim
 * (laravelShim.ts) never implemented - so every upload/read silently had
 * nothing to talk to. This is the direct cause of the shop logo never
 * appearing (ShopSettings.tsx's upload call had nowhere to go), and would
 * equally have broken product cover images, purchase-memo attachments and
 * staff avatar uploads the moment anyone tried them.
 *
 * Authorization below mirrors the *shape* of the original Supabase
 * `storage.objects` RLS policies for these four buckets (pulled read-only
 * from the live project before writing this), with two deliberate,
 * documented deviations:
 *
 *  - `purchase-memos` reads are served as plain public static files instead
 *    of policy-gated signed URLs. The original bucket was NOT public and
 *    its SELECT policy required an `authenticated`-role Postgres session -
 *    but the frontend reads it via a bare `getPublicUrl()` call used in a
 *    plain link/preview with no bearer token attached, which could never
 *    actually have satisfied that policy. Reproducing that exactly would
 *    mean faithfully porting a link that has never worked; serving it as a
 *    real public file (writes stay role-gated) makes this one call site
 *    genuinely functional instead.
 *  - `profile-images` reads stay restricted to the owning user only,
 *    exactly matching the original `profile_images_read` policy, even
 *    though it means a staff member's avatar isn't visible to anyone else
 *    viewing their profile. That is a pre-existing original-system
 *    limitation and is preserved rather than "improved" here.
 *
 * Existing shops' previously-uploaded files (if any ever were, before this
 * gap existed) are not recoverable from here - there was never a Laravel
 * endpoint to have received them. This only affects files no one could
 * actually have successfully uploaded since the Laravel cutover.
 */
class ObjectStorageService
{
    public const BUCKETS = ['shop-branding', 'product-images', 'profile-images', 'purchase-memos'];

    public function assertKnownBucket(string $bucket): void
    {
        if (! in_array($bucket, self::BUCKETS, true)) {
            abort(404, "Unknown storage bucket '{$bucket}'");
        }
    }

    /** `purchase-memos` lives on the public disk (real static URL, no auth
     *  at read time); everything else is private and only ever reachable
     *  through a signed, time-limited stream URL. */
    private function diskFor(string $bucket): string
    {
        return $bucket === 'purchase-memos' ? 'public' : 'local';
    }

    public function assertValidPath(string $path): void
    {
        if ($path === '' || str_contains($path, '..') || str_starts_with($path, '/')) {
            abort(422, 'Invalid storage path');
        }
    }

    /** @return array{0:string,1:?string} [first path segment, second path segment] */
    private function segments(string $path): array
    {
        $parts = explode('/', ltrim($path, '/'));

        return [$parts[0] ?? '', $parts[1] ?? null];
    }

    private function storageKey(string $bucket, string $path): string
    {
        return $bucket.'/'.ltrim($path, '/');
    }

    private function authorizeMutate(string $uid, string $bucket, string $path, bool $isDelete): void
    {
        [$seg1, $seg2] = $this->segments($path);

        $allowed = match ($bucket) {
            'profile-images' => $seg1 === $uid,
            'product-images' => Authz::isSuperAdmin($uid)
                || Authz::hasShopRole($uid, $seg1, ['shop_admin', 'manager', 'inventory_staff']),
            // Original: insert/update allow shop_admin|manager|inventory_staff, delete is shop_admin-only.
            'purchase-memos' => Authz::isSuperAdmin($uid)
                || Authz::hasShopRole($uid, $seg1, $isDelete ? ['shop_admin'] : ['shop_admin', 'manager', 'inventory_staff']),
            // Original: path must start with "shops/{shop_id}/...", write needs shop_admin.
            'shop-branding' => $seg1 === 'shops'
                && (Authz::isSuperAdmin($uid) || Authz::hasShopRole($uid, $seg2, ['shop_admin'])),
            default => false,
        };

        if (! $allowed) {
            abort(403, 'Not authorized for this storage path');
        }
    }

    private function authorizeRead(string $uid, string $bucket, string $path): void
    {
        [$seg1, $seg2] = $this->segments($path);

        $allowed = match ($bucket) {
            'profile-images' => $seg1 === $uid,
            'product-images' => Authz::isSuperAdmin($uid) || Authz::isShopMember($uid, $seg1),
            'purchase-memos' => true, // public static file - see class docblock
            'shop-branding' => $seg1 === 'shops'
                && (Authz::isSuperAdmin($uid) || Authz::isShopMember($uid, $seg2)),
            default => false,
        };

        if (! $allowed) {
            abort(403, 'Not authorized to read this storage path');
        }
    }

    private const SAFE_EXTENSIONS = ['jpg', 'jpeg', 'png', 'webp', 'gif', 'avif', 'heic', 'heif', 'pdf'];

    /**
     * Some buckets are served straight from the web root, so anything the
     * server could execute or the browser could run as a page is refused:
     * both the stored name and the sniffed content must be an image or PDF.
     */
    private function assertSafeFile(string $path, UploadedFile $file): void
    {
        $name = strtolower(basename($path));
        $mime = (string) $file->getMimeType();

        if (! in_array(pathinfo($name, PATHINFO_EXTENSION), self::SAFE_EXTENSIONS, true)
            || preg_match('/\.(php\d?|phtml|phar)(\.|$)|^\./', $name)
            || ! (preg_match('#^image/(?!svg)#', $mime) || $mime === 'application/pdf')) {
            abort(422, 'Only image or PDF files can be uploaded');
        }
    }

    public function upload(string $uid, string $bucket, string $path, UploadedFile $file): void
    {
        $this->assertKnownBucket($bucket);
        $this->assertValidPath($path);
        $this->authorizeMutate($uid, $bucket, $path, false);
        $this->assertSafeFile($path, $file);

        $key = $this->storageKey($bucket, $path);
        Storage::disk($this->diskFor($bucket))
            ->putFileAs(dirname($key), $file, basename($key));
    }

    /** @param  string[]  $paths */
    public function remove(string $uid, string $bucket, array $paths): void
    {
        $this->assertKnownBucket($bucket);
        $keys = [];
        foreach ($paths as $path) {
            $this->assertValidPath($path);
            $this->authorizeMutate($uid, $bucket, $path, true);
            $keys[] = $this->storageKey($bucket, $path);
        }
        Storage::disk($this->diskFor($bucket))->delete($keys);
    }

    /** @return array<int,array{name:string}> */
    public function list(string $uid, string $bucket, string $prefix, int $limit): array
    {
        $this->assertKnownBucket($bucket);
        if ($prefix !== '') {
            // Reuse the mutate-path authorization shape for "may touch this
            // folder" (list() in this app is only ever used right before a
            // remove(), by the owning user's own profile-images folder).
            $this->authorizeMutate($uid, $bucket, rtrim($prefix, '/').'/__probe__', true);
        }

        $disk = Storage::disk($this->diskFor($bucket));
        $key = $this->storageKey($bucket, $prefix === '' ? '.' : $prefix);
        $names = array_map('basename', $disk->files($key));
        sort($names);

        return array_map(fn (string $n) => ['name' => $n], array_slice($names, 0, $limit));
    }

    public function sign(string $uid, string $bucket, string $path, int $expiresIn): string
    {
        $this->assertKnownBucket($bucket);
        $this->assertValidPath($path);
        $this->authorizeRead($uid, $bucket, $path);

        if ($bucket === 'purchase-memos') {
            return $this->publicUrl($bucket, $path);
        }

        return URL::temporarySignedRoute(
            'storage.stream',
            now()->addSeconds($expiresIn),
            ['bucket' => $bucket, 'path' => $path],
        );
    }

    public function publicUrl(string $bucket, string $path): string
    {
        return Storage::disk('public')->url($this->storageKey($bucket, $path));
    }

    /** Called only from the signature-gated `storage.stream` route - the
     *  valid signature IS the authorization (mirrors createSignedUrl()),
     *  so no caller-identity check happens here. */
    public function streamOrAbort(string $bucket, string $path)
    {
        $this->assertKnownBucket($bucket);
        $this->assertValidPath($path);

        $disk = Storage::disk($this->diskFor($bucket));
        $key = $this->storageKey($bucket, $path);
        if (! $disk->exists($key)) {
            abort(404, 'File not found');
        }

        return $disk->response($key);
    }
}
