<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use voku\helper\AntiXSS;
use App\Models\News;
use App\Models\Programs;
use App\Models\News_Contents;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Storage;

class NewsController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        if (session('user')->bidang_id == '1') {
            $news = News::with('user')->orderByDesc('published_at')->get();
        } else {
            $news = News::where('user_id', session('user')->id)->with('user')->orderByDesc('published_at')->get();
        }


        $data = array(
            'head' => "Berita",
            'title' => "Berita",
            'menu' => "Berita",
            'news' => $news
        );

        return view('admin.news.index')->with($data);
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        $program = Programs::orderByDesc('name')->get();

        $data = array(
            'head' => "Berita",
            'title' => "Berita",
            'menu' => "Tambah Berita",
            'program' => $program
        );

        return view('admin.news.add')->with($data);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $this->decodeEncodedContent($request, 'newsContent', 'newsContent_encoded');

        $antiXss = new AntiXSS();
        
        // 1. VALIDASI
        $validated = $request->validate([
            // 'program' => 'required',
            'title' => 'required|string|min:3',
            'thumbnail' => 'required_without:thumbnail_uploaded|nullable|image|mimes:jpg,jpeg,png|max:2048',
            'thumbnail_uploaded' => 'required_without:thumbnail|nullable|string',
            'status' => 'required|in:published,draft',
            'published_at' => 'required|date',
            'newsContent' => 'required',
            'foto_konten' => 'nullable|array',
            'foto_konten.*' => 'nullable|image|mimes:jpg,jpeg,png|max:2048',
            'foto_konten_uploaded' => 'nullable|array',
            'foto_konten_uploaded.*' => 'nullable|string',
        ]);

        // 2. UPLOAD THUMBNAIL
        $thumbnailPath = null;

        if ($request->hasFile('thumbnail')) {
            $file = $request->file('thumbnail');

            // nama file aman & unik
            $filename = Str::slug($request->title) . '-' . time() . '.' . $file->getClientOriginalExtension();

            $thumbnailPath = $file->storeAs(
                'news/thumbnail',
                $filename,
                'public'
            );
        } elseif ($request->filled('thumbnail_uploaded')) {
            $thumbnailPath = $this->moveUploadedTmpFile(
                $request->input('thumbnail_uploaded'),
                'news/thumbnail',
                Str::slug($request->title) . '-' . time()
            );
        }

        if (!$thumbnailPath) {
            return back()->with('error', 'Thumbnail tidak valid atau gagal diupload. Silakan coba lagi.');
        }

        $content = $antiXss->xss_clean($request->newsContent);
        $content = $this->moveTmpImages($content);


        $title = $antiXss->xss_clean($request->title);
        $slug = $this->generateUniqueSlugNews($title);
        
        // 3. SIMPAN DATA
        $news = News::create([
            'user_id' => session('user')->id,
            // 'program_id' => $antiXss->xss_clean($request->program),
            'program_id' => null,
            'title' => $title,
            'slug' => $slug,
            'thumbnail' => $thumbnailPath,
            'content' => $content,
            'status' => $antiXss->xss_clean($request->status),
            'published_at' => $antiXss->xss_clean($request->published_at)
        ]);

        $dataKonten = [];
        $urutan = 0;

        $files = $request->file('foto_konten');
        if ($files) {
            foreach ($files as $file) {
                $urutan++;
                $filename = Str::slug($request->title)
                    . '-' . $urutan
                    . '-' . time()
                    . '.' . $file->getClientOriginalExtension();

                $path = $file->storeAs('news/content', $filename, 'public');

                $dataKonten[] = [
                    'news_id' => $news->id,
                    'file' => $path,
                    'urutan' => $urutan,
                    'created_at' => now(),
                    'updated_at' => now(),
                ];
            }
        }

        $uploadedKonten = $request->input('foto_konten_uploaded', []);
        if (is_array($uploadedKonten)) {
            foreach ($uploadedKonten as $tmpPath) {
                $urutan++;
                $movedPath = $this->moveUploadedTmpFile(
                    $tmpPath,
                    'news/content',
                    Str::slug($request->title) . '-' . $urutan . '-' . time()
                );

                if ($movedPath) {
                    $dataKonten[] = [
                        'news_id' => $news->id,
                        'file' => $movedPath,
                        'urutan' => $urutan,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ];
                }
            }
        }

        if (!empty($dataKonten)) {
            News_Contents::insert($dataKonten);
        }

        $this->cleanupTempDirectory();

        // 4. REDIRECT
        return redirect()
            ->route('admin-berita.index')
            ->with('success', 'Berita berhasil ditambahkan');
    }

    private function cleanupTempDirectory()
    {
        $tmpDir = 'tmp/news';
        if (Storage::disk('public')->exists($tmpDir)) {
            $files = Storage::disk('public')->files($tmpDir);
            if (empty($files)) {
                Storage::disk('public')->deleteDirectory($tmpDir);
            }
        }
    }

    /**
     * Display the specified resource.
     */
    public function show(string $slug)
    {

    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(string $slug)
    {
        $news = News::where('slug', $slug)->with('contents')->firstOrFail();
        $user = session('user');

        if ($user->bidang_id != 1 && $user->id != $news->user_id) {
            abort(403);
        }

        $fileExists = $news->thumbnail && Storage::disk('public')->exists('/' . $news->thumbnail);

        $program = Programs::orderByDesc('name')->get();

        $data = array(
            'head' => "Berita",
            'title' => "Berita",
            'menu' => "Ubah Berita",
            'news' => $news,
            'fileExists' => $fileExists,
            'program' => $program
        );
        return view('admin/news/edit')->with($data);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, $id)
    {
        $this->decodeEncodedContent($request, 'newsContent', 'newsContent_encoded');

        $antiXss = new AntiXSS();

        $validated = $request->validate([
            // 'program' => 'required',
            'title' => 'required|string|min:3',
            'thumbnail' => 'nullable|image|mimes:jpg,jpeg,png|max:2048',
            'thumbnail_uploaded' => 'nullable|string',
            'status' => 'required|in:published,draft',
            'published_at' => 'required|date',
            'newsContent' => 'required',
            'foto_konten' => 'nullable|array',
            'foto_konten.*' => 'nullable|image|mimes:jpg,jpeg,png|max:2048',
            'foto_konten_uploaded' => 'nullable|array',
            'foto_konten_uploaded.*' => 'nullable|string',
        ]);

        $news = News::findOrFail($id);
        $user = session('user');

        if ($user->bidang_id != 1 && $user->id != $news->user_id) {
            abort(403);
        }

        $thumbnailPath = $news->thumbnail;
        if ($request->hasFile('thumbnail')) {
            $this->deleteFileIfExists($news->thumbnail);

            $file = $request->file('thumbnail');
            $filename = Str::slug($request->title) . '-' . time() . '.' . $file->getClientOriginalExtension();

            $thumbnailPath = $file->storeAs(
                'news/thumbnail',
                $filename,
                'public'
            );
        } elseif ($request->filled('thumbnail_uploaded')) {
            $movedThumb = $this->moveUploadedTmpFile(
                $request->input('thumbnail_uploaded'),
                'news/thumbnail',
                Str::slug($request->title) . '-' . time()
            );

            if ($movedThumb) {
                $this->deleteFileIfExists($news->thumbnail);
                $thumbnailPath = $movedThumb;
            }
        }

        $content = $antiXss->xss_clean($request->newsContent);
        $content = $this->moveTmpImages($content);

        $title = $antiXss->xss_clean($request->title);
        $slug = $news->slug;

        if (strtolower($news->title) !== strtolower($title)) {
            $slug = $this->generateUniqueSlugNews($title);
        }

        $news->update([
            'user_id' => session('user')->id,
            // 'program_id' => $antiXss->xss_clean($request->program),
            'program_id' => null,
            'title' => $title,
            'slug' => $slug,
            'thumbnail' => $thumbnailPath,
            'content' => $content,
            'status' => $antiXss->xss_clean($request->status),
            'published_at' => $antiXss->xss_clean($request->published_at),
            'updated_at' => now()
        ]);

        if ($request->filled('hapus_konten')) {

            $kontens = News_Contents::whereIn('id', $request->hapus_konten)
                ->where('news_id', $news->id)
                ->get();

            foreach ($kontens as $konten) {
                Storage::disk('public')->delete($konten->file);
                $konten->delete();
            }
        }

        // 3️⃣ TAMBAH konten baru (kalau ada)
        $urutanTerakhir = $news->contents()->max('urutan') ?? 0;
        $dataKonten = [];

        if ($request->hasFile('foto_konten')) {
            foreach ($request->file('foto_konten') as $file) {
                $urutanTerakhir++;
                $filename = Str::slug($request->title)
                    . '-' . $urutanTerakhir
                    . '-' . time()
                    . '.' . $file->getClientOriginalExtension();

                $path = $file->storeAs('news/content', $filename, 'public');

                $dataKonten[] = [
                    'news_id' => $news->id,
                    'file' => $path,
                    'urutan' => $urutanTerakhir,
                    'created_at' => now(),
                    'updated_at' => now(),
                ];
            }
        }

        $uploadedKonten = $request->input('foto_konten_uploaded', []);
        if (is_array($uploadedKonten)) {
            foreach ($uploadedKonten as $tmpPath) {
                $urutanTerakhir++;
                $movedPath = $this->moveUploadedTmpFile(
                    $tmpPath,
                    'news/content',
                    Str::slug($request->title) . '-' . $urutanTerakhir . '-' . time()
                );

                if ($movedPath) {
                    $dataKonten[] = [
                        'news_id' => $news->id,
                        'file' => $movedPath,
                        'urutan' => $urutanTerakhir,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ];
                }
            }
        }

        if (!empty($dataKonten)) {
            News_Contents::insert($dataKonten);
        }

        $this->cleanupTempDirectory();

        return redirect()
            ->route('admin-berita.index')
            ->with('success', 'Berita berhasil diperbarui');
    }

    // Helper methods
    private function moveUploadedTmpFile(?string $tmpPath, string $targetDir, string $baseName): ?string
    {
        if (!$tmpPath || !preg_match('/^tmp\/[a-zA-Z0-9._-]+$/', $tmpPath)) {
            return null;
        }

        if (!Storage::disk('public')->exists($tmpPath)) {
            return null;
        }

        $ext = strtolower(pathinfo($tmpPath, PATHINFO_EXTENSION));
        if (!in_array($ext, ['jpg', 'jpeg', 'png'], true)) {
            return null;
        }

        $targetPath = trim($targetDir, '/') . '/' . $baseName . '.' . $ext;
        Storage::disk('public')->move($tmpPath, $targetPath);

        return $targetPath;
    }

    private function decodeEncodedContent(Request $request, string $targetField, string $encodedField): void
    {
        if ($request->filled($encodedField)) {
            $decoded = base64_decode($request->input($encodedField), true);
            if ($decoded !== false) {
                $request->merge([$targetField => $decoded]);
            }
        }
    }

    private function moveTmpImages(string $content): string
    {
        preg_match_all('/<img[^>]+src="([^">]+)"/', $content, $matches);

        if (!empty($matches[1])) {
            foreach ($matches[1] as $src) {
                try {
                    $decodedSrc = urldecode($src);

                    $patterns = [
                        '/storage/tmp/',
                        '../storage/tmp/',
                        '../../storage/tmp/',
                        'storage/tmp/',
                        '/public/storage/tmp/'
                    ];

                    $isTmpImage = false;
                    $relativePath = '';

                    foreach ($patterns as $pattern) {
                        if (strpos($decodedSrc, $pattern) !== false) {
                            $isTmpImage = true;
                            $relativePath = $this->extractRelativePath($decodedSrc, $pattern);
                            break;
                        }
                    }

                    if ($isTmpImage && $relativePath) {
                        $relativePath = $this->normalizePath($relativePath);

                        if (Str::startsWith($relativePath, 'tmp/')) {
                            $newPath = str_replace('tmp/', 'news/content/', $relativePath);

                            if (Storage::disk('public')->exists($relativePath)) {
                                Storage::disk('public')->move($relativePath, $newPath);

                                $newUrl = asset('storage/' . $newPath);
                                $content = str_replace($src, $newUrl, $content);
                            }
                        }
                    }
                } catch (\Exception $e) {
                    \Log::error('Error moving tmp image: ' . $e->getMessage(), ['src' => $src]);
                    continue;
                }
            }
        }

        return $content;
    }

    private function extractRelativePath($src, $pattern)
    {
        // Ekstrak bagian setelah pattern
        $position = strpos($src, $pattern);
        if ($position !== false) {
            $path = substr($src, $position + strlen($pattern));
            return 'tmp/' . ltrim($path, '/');
        }
        return '';
    }

    private function normalizePath($path)
    {
        // Hapus path traversal yang berbahaya
        $path = str_replace('../', '', $path);
        $path = str_replace('..\\', '', $path);

        // Hapus leading/trailing slashes
        $path = trim($path, '/');

        return $path;
    }

    /**
     * Delete file if it exists in storage
     */
    private function deleteFileIfExists($filePath)
    {
        if ($filePath && Storage::disk('public')->exists($filePath)) {
            Storage::disk('public')->delete($filePath);
            return true;
        }
        return false;
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(string $slug)
    {
        $news = News::where('slug', $slug)->with('contents')->firstOrFail();
        $user = session('user');

        if ($user->bidang_id != 1 && $user->id != $news->user_id) {
            abort(403);
        }
        // hapus thumbnail
        if ($news->thumbnail && Storage::disk('public')->exists($news->thumbnail)) {
            Storage::disk('public')->delete($news->thumbnail);
        }

        // hapus gambar konten
        if ($news->content) {
            preg_match_all('/<img[^>]+src="([^">]+)"/i', $news->content, $matches);
            foreach ($matches[1] ?? [] as $src) {
                $path = parse_url($src, PHP_URL_PATH);
                if ($path && str_starts_with($path, '/storage/news/content/')) {
                    $file = ltrim(str_replace('/storage/', '', $path), '/');
                    Storage::disk('public')->delete($file);
                }
            }
        }

        foreach ($news->contents as $konten) {
            Storage::disk('public')->delete($konten->file);
        }

        $news->delete();

        return response()->json([
            'message' => 'Berita berhasil dihapus'
        ]);
    }

    function generateUniqueSlugNews($title)
    {
        $slug = Str::limit(Str::slug($title), 150, '');
        $originalSlug = $slug;
        $count = 1;

        while (News::where('slug', $slug)->exists()) {
            $slug = $originalSlug . '-' . $count;
            $count++;
        }

        return $slug;
    }
}
