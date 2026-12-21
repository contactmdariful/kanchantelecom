<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Storage\ObjectStorageService;
use Illuminate\Http\Request;

/**
 * HTTP surface for `supabase.storage.from(bucket)...` calls, routed here by
 * the frontend's Laravel shim (`laravelShim.ts`). See
 * App\Services\Storage\ObjectStorageService for why this exists and the
 * authorization rules it enforces.
 */
class StorageController extends Controller
{
    public function __construct(private ObjectStorageService $storage) {}

    private function uid(): string
    {
        $uid = auth('sanctum')->id();
        if (! $uid) {
            abort(401, 'Unauthenticated');
        }

        return (string) $uid;
    }

    public function upload(Request $request, string $bucket)
    {
        $uid = $this->uid();
        $request->validate([
            'path' => ['required', 'string', 'max:500'],
            // 20 MB ceiling - generous for logos/photos/memos, well under
            // typical PHP upload_max_filesize/post_max_size on shared cPanel.
            'file' => ['required', 'file', 'max:20480'],
        ]);

        $path = (string) $request->input('path');
        $this->storage->upload($uid, $bucket, $path, $request->file('file'));

        return response()->json(['data' => ['path' => $path], 'error' => null]);
    }

    public function remove(Request $request, string $bucket)
    {
        $uid = $this->uid();
        $request->validate([
            'paths' => ['required', 'array', 'min:1', 'max:200'],
            'paths.*' => ['string'],
        ]);

        $this->storage->remove($uid, $bucket, $request->input('paths'));

        return response()->json(['data' => ['removed' => count($request->input('paths'))], 'error' => null]);
    }

    public function list(Request $request, string $bucket)
    {
        $uid = $this->uid();
        $prefix = (string) $request->query('prefix', '');
        $limit = min((int) $request->query('limit', 100), 1000);

        $data = $this->storage->list($uid, $bucket, $prefix, $limit);

        return response()->json(['data' => $data, 'error' => null]);
    }

    public function sign(Request $request, string $bucket)
    {
        $uid = $this->uid();
        $request->validate([
            'path' => ['required', 'string'],
            'expiresIn' => ['required', 'integer', 'min:1', 'max:'.(60 * 60 * 24 * 365 * 2)],
        ]);

        $url = $this->storage->sign($uid, $bucket, (string) $request->input('path'), (int) $request->input('expiresIn'));

        return response()->json(['signedUrl' => $url]);
    }

    public function signBatch(Request $request, string $bucket)
    {
        $uid = $this->uid();
        $request->validate([
            'paths' => ['required', 'array', 'min:1', 'max:200'],
            'paths.*' => ['string'],
            'expiresIn' => ['required', 'integer', 'min:1'],
        ]);

        $expiresIn = (int) $request->input('expiresIn');
        $out = [];
        foreach ($request->input('paths') as $path) {
            try {
                $out[] = ['path' => $path, 'signedUrl' => $this->storage->sign($uid, $bucket, (string) $path, $expiresIn)];
            } catch (\Throwable $e) {
                // Matches supabase-js's own createSignedUrls(): a per-item
                // failure (not found / not authorized for this one path)
                // doesn't fail the whole batch.
                $out[] = ['path' => $path, 'signedUrl' => null];
            }
        }

        return response()->json(['data' => $out, 'error' => null]);
    }

    /** Public, signature-gated streaming endpoint for private buckets - the
     *  valid signature itself is the authorization (see ObjectStorageService
     *  class docblock for why: this URL is embedded directly in <img src>/
     *  <a href>, which cannot carry a bearer token). */
    public function stream(string $bucket, string $path)
    {
        return $this->storage->streamOrAbort($bucket, $path);
    }
}
