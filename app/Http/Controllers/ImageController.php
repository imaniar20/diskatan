<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class ImageController extends Controller
{
    public function upload(Request $request)
    {
        $request->validate([
            'file' => 'required|image|mimes:jpg,jpeg,png|max:2048'
        ]);

        $file = $request->file('file');
        $name = 'content-' . time() . '-' . Str::random(5) . '.' . $file->extension();

        $path = $file->storeAs('tmp', $name, 'public');

        return response()->json([
            'location' => asset('storage/' . $path)
        ]);
    }

    public function uploadChunk(Request $request)
    {
        $request->validate([
            'upload_id' => ['required', 'string', 'regex:/^[a-zA-Z0-9_-]{16,64}$/'],
            'chunk_index' => 'required|integer|min:0|max:79',
            'total_chunks' => 'required|integer|min:1|max:80',
            'chunk_data' => ['required_without:chunk', 'nullable', 'string', 'max:80000', 'regex:/^[a-zA-Z0-9_-]+$/'],
            'chunk' => 'required_without:chunk_data|nullable|file|max:100',
        ]);

        $uploadId = $request->input('upload_id');
        $chunkIndex = (int) $request->input('chunk_index');
        $totalChunks = (int) $request->input('total_chunks');

        if ($chunkIndex >= $totalChunks) {
            return response()->json(['message' => 'Index chunk tidak valid.'], 422);
        }

        if ($request->filled('chunk_data')) {
            $b64 = strtr($request->input('chunk_data'), '-_', '+/');
            $pad = strlen($b64) % 4;
            if ($pad > 0) {
                $b64 .= str_repeat('=', 4 - $pad);
            }
            $rawChunk = base64_decode($b64, true);
            if ($rawChunk === false) {
                return response()->json(['message' => 'Data chunk tidak valid.'], 422);
            }
        } else {
            $rawChunk = file_get_contents($request->file('chunk')->getRealPath());
        }

        $this->cleanupStaleChunks();

        $chunkDir = 'chunk_uploads/' . $uploadId;
        Storage::disk('local')->makeDirectory($chunkDir);

        $chunkPath = $chunkDir . '/part_' . str_pad((string) $chunkIndex, 4, '0', STR_PAD_LEFT);
        Storage::disk('local')->put($chunkPath, $rawChunk);

        if ($chunkIndex < $totalChunks - 1) {
            return response()->json([
                'done' => false,
                'chunk_index' => $chunkIndex,
            ]);
        }

        // Gabungkan semua chunk di file sementara lokal
        $assembledRelPath = $chunkDir . '/assembled.bin';
        $assembledAbsPath = Storage::disk('local')->path($assembledRelPath);
        $out = fopen($assembledAbsPath, 'wb');

        if (!$out) {
            Storage::disk('local')->deleteDirectory($chunkDir);
            return response()->json(['message' => 'Gagal menyiapkan file sementara.'], 500);
        }

        $totalSize = 0;
        $maxBytes = 2 * 1024 * 1024; // 2MB

        try {
            for ($i = 0; $i < $totalChunks; $i++) {
                $partRelPath = $chunkDir . '/part_' . str_pad((string) $i, 4, '0', STR_PAD_LEFT);
                if (!Storage::disk('local')->exists($partRelPath)) {
                    fclose($out);
                    Storage::disk('local')->deleteDirectory($chunkDir);
                    return response()->json(['message' => 'Potongan file tidak lengkap.'], 422);
                }

                $partData = Storage::disk('local')->get($partRelPath);
                $totalSize += strlen($partData);

                if ($totalSize > $maxBytes) {
                    fclose($out);
                    Storage::disk('local')->deleteDirectory($chunkDir);
                    return response()->json(['message' => 'Ukuran gambar maksimal 2MB.'], 422);
                }

                fwrite($out, $partData);
            }
            fclose($out);

            // Validasi benar-benar file gambar (getimagesize + finfo jika tersedia)
            $imgInfo = @getimagesize($assembledAbsPath);
            $mime = $imgInfo['mime'] ?? null;
            if (class_exists(\finfo::class)) {
                $finfo = new \finfo(FILEINFO_MIME_TYPE);
                $finfoMime = $finfo->file($assembledAbsPath);
                if ($finfoMime && $finfoMime !== $mime) {
                    $mime = null;
                }
            }
            $allowedMimes = [
                'image/jpeg' => 'jpg',
                'image/png' => 'png',
            ];

            if ($imgInfo === false || !isset($allowedMimes[$mime])) {
                Storage::disk('local')->deleteDirectory($chunkDir);
                return response()->json(['message' => 'File harus berupa gambar berformat PNG, JPG, atau JPEG.'], 422);
            }

            $ext = $allowedMimes[$mime];
            $filename = 'upload-' . time() . '-' . Str::random(8) . '.' . $ext;
            $publicTmpPath = 'tmp/' . $filename;

            Storage::disk('public')->put($publicTmpPath, file_get_contents($assembledAbsPath));
            Storage::disk('local')->deleteDirectory($chunkDir);

            return response()->json([
                'done' => true,
                'path' => $publicTmpPath,
                'location' => asset('storage/' . $publicTmpPath),
            ]);
        } catch (\Throwable $e) {
            if (is_resource($out)) {
                fclose($out);
            }
            Storage::disk('local')->deleteDirectory($chunkDir);
            \Log::error('Chunk upload error: ' . $e->getMessage());
            return response()->json(['message' => 'Gagal memproses upload gambar.'], 500);
        }
    }

    private function cleanupStaleChunks(): void
    {
        $baseDir = Storage::disk('local')->path('chunk_uploads');
        if (!is_dir($baseDir)) {
            return;
        }

        $cutoff = time() - 7200; // 2 jam
        foreach (glob($baseDir . '/*', GLOB_ONLYDIR) ?: [] as $dir) {
            if (@filemtime($dir) < $cutoff) {
                Storage::disk('local')->deleteDirectory('chunk_uploads/' . basename($dir));
            }
        }
    }

    public function download($filename)
    {
        $filename = ltrim($filename, '/'); // jaga-jaga

        if (!Storage::disk('public')->exists($filename)) {
            abort(404, 'File tidak ditemukan');
        }

        return Storage::disk('public')->download($filename);
    }
}
