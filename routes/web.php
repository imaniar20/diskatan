<?php

use App\Models\Programs;
use Illuminate\Support\Facades\Route;

use App\Http\Middleware\CheckLogin;

use App\Http\Controllers\HomeController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\AgendasController;
use App\Http\Controllers\NewsController;
use App\Http\Controllers\ImageController;
use App\Http\Controllers\SurveyController;
use App\Http\Controllers\DashboardsController;
use App\Http\Controllers\ProgramsController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\KategoriController;
use App\Http\Controllers\BidangsController;
use App\Http\Controllers\MessageController;
use App\Http\Controllers\ProductionsController;
use App\Http\Controllers\AdminPadiPalawijaController;
use App\Http\Controllers\AdminSayuranController;
use App\Http\Controllers\AdminTanamanPanganController;
use App\Http\Controllers\AdminHortikulturaUtamaController;
use App\Http\Controllers\AdminPerkebunanUtamaController;
use App\Http\Controllers\AdminPerkebunanController;
use App\Http\Controllers\AdminKomoditasController;

use App\Models\Agendas;
use App\Models\News;
use App\Models\User;
use App\Models\Bidangs;
use App\Models\Progams;
use App\Models\Kategori;

use SebastianBergmann\CodeCoverage\Report\Html\Dashboard;


/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider and all of them will
| be assigned to the "web" middleware group. Make something great!
|
*/

Route::get('/', [HomeController::class, 'index'])->name('home');

Route::post('/survey', [SurveyController::class, 'store'])->name('survey.store');

Route::post('/contact', [MessageController::class, 'store'])
    ->name('contact.store');

// profil
Route::get('/visi-misi', [HomeController::class, 'visiMisi']);
Route::get('/sejarah', [HomeController::class, 'sejarah']);
Route::get('/struktur', [HomeController::class, 'struktur']);
Route::get('/tupoksi', [HomeController::class, 'tupoksi']);
Route::get('/daftar-pejabat', [HomeController::class, 'daftarPejabat']);

// agenda
Route::get('/agenda', [HomeController::class, 'agenda']);
Route::get('/agenda/{slug}', [HomeController::class, 'agendaDetail'])->name('agenda.detail');
Route::post('/agenda/cari', [HomeController::class, 'filterAgendas'])->name('agenda.filter');

// berita
Route::get('/berita', [HomeController::class, 'berita']);
Route::get('/berita/{slug}', [HomeController::class, 'beritaDetail'])->name('berita.detail');
Route::post('/berita/cari', [HomeController::class, 'filterNews'])->name('berita.filter');

//progaram
Route::get('/program', [HomeController::class, 'program']);
Route::get('/program/{slug}', [HomeController::class, 'program_selection']);

//data dan informasi
Route::get('/datadaninformasi', [HomeController::class, 'dataDanInformasi']);

//layanan
Route::get('/layanan', [HomeController::class, 'layanan']);
Route::get('/layanan/survei-kepuasan', [\App\Http\Controllers\Public\SurveiKepuasanPublicController::class, 'index'])->name('survei.index');
Route::post('/layanan/survei-kepuasan', [\App\Http\Controllers\Public\SurveiKepuasanPublicController::class, 'store'])->name('survei.store');

Route::get('/news/kategori/{id}', [HomeController::class, 'byKategori']);

// Maintenance preview
Route::get('/maintenance', function () {
    return response()->view('errors.503', [], 503);
})->name('maintenance');

Route::get('/login', [AuthController::class, 'showLoginForm'])->name('login');
Route::post('/login', [AuthController::class, 'login']);
Route::get('/logout', [AuthController::class, 'logout'])->name('logout');

Route::group(['middleware' => 'auth'], function () {
    Route::middleware([CheckLogin::class])->group(function () {
        Route::get('/admin-dashboard', function () {
            $yearBefore = date('Y') - 1;
            $yearNow = date('Y');
            $years = [$yearBefore, $yearNow];

            //Agenda -------------------------------------------------------------------------------------------
            $chartAgenda = [];

            foreach ($years as $y) {
                $monthly = Agendas::selectRaw('MONTH(`date`) as month, COUNT(*) as total')
                    ->whereYear('date', $y)
                    ->groupByRaw('MONTH(`date`)')
                    ->orderByRaw('MONTH(`date`)')
                    ->get()
                    ->pluck('total', 'month'); // jadi key → month, value → total

                // handle bulan kosong → isi 0
                $chartAgenda[$y] = collect(range(1, 12))->map(function ($m) use ($monthly) {
                    return $monthly[$m] ?? 0;
                });
            }


            $agendaBefore = Agendas::whereYear('date', date('Y') - 1)->count();
            $agendaAfter = Agendas::whereYear('date', date('Y'))->count();

            if ($agendaBefore > 0) {
                $agendaGrowth = (($agendaAfter - $agendaBefore) / $agendaBefore) * 100;
            } else {
                $agendaGrowth = 0;
            }
            $agendaGrowth = round($agendaGrowth, 0) + 100;

            //Berita -------------------------------------------------------------------------------------------
            $chartNews = [];

            foreach ($years as $y) {
                $monthly = News::selectRaw('MONTH(`published_at`) as month, COUNT(*) as total')
                    ->whereYear('published_at', $y)
                    ->groupByRaw('MONTH(`published_at`)')
                    ->orderByRaw('MONTH(`published_at`)')
                    ->get()
                    ->pluck('total', 'month'); // jadi key → month, value → total

                // handle bulan kosong → isi 0
                $chartNews[$y] = collect(range(1, 12))->map(function ($m) use ($monthly) {
                    return $monthly[$m] ?? 0;
                });
            }


            $newsBefore = News::whereYear('published_at', date('Y') - 1)->count();
            $newsAfter = News::whereYear('published_at', date('Y'))->count();

            if ($newsBefore > 0) {
                $newsGrowth = (($newsAfter - $newsBefore) / $newsBefore) * 100;
            } else {
                $newsGrowth = 0;
            }
            $newsGrowth = round($newsGrowth, 0) + 100;


            //Bidang -------------------------------------------------------------------------------------------
            $bidang = Bidangs::with('user')->get();

            $agenda = Agendas::count();
            $news = News::count();
            $user = User::count();
            $program = Programs::count();
            $kategori = Kategori::count();

            $data = array(
                'head' => "Dashboard",
                'title' => "Dashboard",
                'menu' => "Dashboard",

                'chartAgenda' => $chartAgenda,
                'agendaBefore' => $agendaBefore,
                'agendaAfter' => $agendaAfter,
                'agendaGrowth' => $agendaGrowth,

                'chartNews' => $chartNews,
                'newsBefore' => $newsBefore,
                'newsAfter' => $newsAfter,
                'newsGrowth' => $newsGrowth,

                'agenda' => $agenda,
                'news' => $news,
                'user' => $user,
                'bidang' => $bidang,
                'program' => $program,
                'kategori' => $kategori
            );

            return view('admin.home.index')->with($data);
        });
    });

    Route::resource('/admin-data', DashboardsController::class);

    Route::resource('/admin-agenda', AgendasController::class);

    Route::resource('/admin-berita', NewsController::class);

    Route::resource('/admin-program', ProgramsController::class);

    Route::resource('/admin-produksi', ProductionsController::class);

    // Tanaman Pangan
    Route::post('/admin-padi-palawija/import', [AdminPadiPalawijaController::class, 'import'])->name('admin-padi-palawija.import');
    Route::get('/admin-padi-palawija/export', [AdminPadiPalawijaController::class, 'export'])->name('admin-padi-palawija.export');
    Route::delete('/admin-padi-palawija/clear', [AdminPadiPalawijaController::class, 'clear'])->name('admin-padi-palawija.clear');
    Route::resource('/admin-padi-palawija', AdminPadiPalawijaController::class);
    Route::post('/admin-tanaman-pangan/import', [AdminTanamanPanganController::class, 'import'])->name('admin-tanaman-pangan.import');
    Route::get('/admin-tanaman-pangan/export', [AdminTanamanPanganController::class, 'export'])->name('admin-tanaman-pangan.export');
    Route::delete('/admin-tanaman-pangan/clear', [AdminTanamanPanganController::class, 'clear'])->name('admin-tanaman-pangan.clear');
    Route::resource('/admin-tanaman-pangan', AdminTanamanPanganController::class);

    // Hortikultura
    Route::post('/admin-hortikultura-utama/import', [AdminHortikulturaUtamaController::class, 'import'])->name('admin-hortikultura-utama.import');
    Route::get('/admin-hortikultura-utama/export', [AdminHortikulturaUtamaController::class, 'export'])->name('admin-hortikultura-utama.export');
    Route::delete('/admin-hortikultura-utama/clear', [AdminHortikulturaUtamaController::class, 'clear'])->name('admin-hortikultura-utama.clear');
    Route::resource('/admin-hortikultura-utama', AdminHortikulturaUtamaController::class);
    Route::post('/admin-sayuran/import', [AdminSayuranController::class, 'import'])->name('admin-sayuran.import');
    Route::get('/admin-sayuran/export', [AdminSayuranController::class, 'export'])->name('admin-sayuran.export');
    Route::delete('/admin-sayuran/clear', [AdminSayuranController::class, 'clear'])->name('admin-sayuran.clear');
    Route::resource('/admin-sayuran', AdminSayuranController::class);

    // Perkebunan
    Route::post('/admin-perkebunan-utama/import', [AdminPerkebunanUtamaController::class, 'import'])->name('admin-perkebunan-utama.import');
    Route::get('/admin-perkebunan-utama/export', [AdminPerkebunanUtamaController::class, 'export'])->name('admin-perkebunan-utama.export');
    Route::delete('/admin-perkebunan-utama/clear', [AdminPerkebunanUtamaController::class, 'clear'])->name('admin-perkebunan-utama.clear');
    Route::resource('/admin-perkebunan-utama', AdminPerkebunanUtamaController::class);
    Route::post('/admin-perkebunan-tahunan/import', [AdminPerkebunanController::class, 'import'])->name('admin-perkebunan-tahunan.import');
    Route::get('/admin-perkebunan-tahunan/export', [AdminPerkebunanController::class, 'export'])->name('admin-perkebunan-tahunan.export');
    Route::delete('/admin-perkebunan-tahunan/clear', [AdminPerkebunanController::class, 'clear'])->name('admin-perkebunan-tahunan.clear');
    Route::resource('/admin-perkebunan-tahunan', AdminPerkebunanController::class);

    Route::resource('/admin-kategori', KategoriController::class);

    Route::resource('/admin-bidang', BidangsController::class);

    Route::resource('/admin-user', UserController::class);
    Route::post('/cek-username', [UserController::class, 'cekUsername'])->name('cek.username');

    // Master Komoditas
    Route::delete('/admin-komoditas/clear-data', [AdminKomoditasController::class, 'clearData'])->name('admin.komoditas.clear-data');
    Route::patch('/admin-komoditas/{id}/toggle', [AdminKomoditasController::class, 'toggleStatus'])->name('admin.komoditas.toggle');
    Route::resource('/admin-komoditas', AdminKomoditasController::class)->names('admin.komoditas');

    Route::post('/admin/upload-image', [ImageController::class, 'upload'])
        ->middleware('web')
        ->name('admin.upload-image');

    Route::post('/admin/upload-chunk', [ImageController::class, 'uploadChunk'])
        ->name('admin.upload-chunk');

    Route::get('/download/{filename}', [ImageController::class, 'download'])
        ->where('filename', '.*')
        ->name('download.file');

    // Survei Kepuasan Admin
    Route::prefix('admin-survei-kepuasan')->name('admin.survei.')->group(function() {
        Route::get('/', [\App\Http\Controllers\Admin\SurveiKepuasanAdminController::class, 'index'])->name('index');
        Route::get('/detail/{id}', [\App\Http\Controllers\Admin\SurveiKepuasanAdminController::class, 'detail'])->name('detail');
        Route::delete('/destroy/{id}', [\App\Http\Controllers\Admin\SurveiKepuasanAdminController::class, 'destroy'])->name('destroy');
        Route::get('/export-csv', [\App\Http\Controllers\Admin\SurveiKepuasanAdminController::class, 'exportCsv'])->name('export');

        // Master Pertanyaan
        Route::get('/pertanyaan', [\App\Http\Controllers\Admin\SurveiPertanyaanAdminController::class, 'index'])->name('pertanyaan.index');
        Route::post('/pertanyaan', [\App\Http\Controllers\Admin\SurveiPertanyaanAdminController::class, 'store'])->name('pertanyaan.store');
        Route::put('/pertanyaan/{id}', [\App\Http\Controllers\Admin\SurveiPertanyaanAdminController::class, 'update'])->name('pertanyaan.update');
        Route::delete('/pertanyaan/{id}', [\App\Http\Controllers\Admin\SurveiPertanyaanAdminController::class, 'destroy'])->name('pertanyaan.destroy');

        // Master Layanan
        Route::get('/layanan', [\App\Http\Controllers\Admin\SurveiLayananAdminController::class, 'index'])->name('layanan.index');
        Route::post('/layanan', [\App\Http\Controllers\Admin\SurveiLayananAdminController::class, 'store'])->name('layanan.store');
        Route::put('/layanan/{id}', [\App\Http\Controllers\Admin\SurveiLayananAdminController::class, 'update'])->name('layanan.update');
        Route::delete('/layanan/{id}', [\App\Http\Controllers\Admin\SurveiLayananAdminController::class, 'destroy'])->name('layanan.destroy');
    });
});