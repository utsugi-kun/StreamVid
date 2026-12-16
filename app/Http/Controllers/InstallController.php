<?php
namespace App\Http\Controllers;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

// Installer web seperti WordPress.
class InstallController extends Controller {
    // Cek kebutuhan server.
    public function checks(): array {
        return [
            ['PHP >= 8.2', version_compare(PHP_VERSION,'8.2','>=')],
            ['PDO MySQL', extension_loaded('pdo_mysql')],
            ['Mbstring', extension_loaded('mbstring')],
            ['OpenSSL', extension_loaded('openssl')],
            ['Fileinfo', extension_loaded('fileinfo')],
            ['GD (images)', extension_loaded('gd')],
            ['cURL', extension_loaded('curl')],
            ['storage/ writable', is_writable(storage_path())],
            ['bootstrap/cache writable', is_writable(base_path('bootstrap/cache'))],
            ['FFmpeg (optional, thumbnails)', function_exists('shell_exec') && (bool)trim((string)@shell_exec('command -v ffmpeg'))],
        ];
    }
    // Tampilkan wizard instalasi.
    public function index() { return view('install',['checks'=>$this->checks()]); }
    // Uji koneksi database MySQL.
    public function testDb(Request $r) {
        $data = $r->validate(['db_host'=>'required|string','db_port'=>'required|integer','db_database'=>'required|string','db_username'=>'required|string','db_password'=>'nullable|string']);
        try {
            $pdo = new \PDO("mysql:host={$data['db_host']};port={$data['db_port']};dbname={$data['db_database']}",
                $data['db_username'],$data['db_password']??'',[\PDO::ATTR_TIMEOUT=>5]);
            return response()->json(['ok'=>true,'message'=>'Database connection successful.']);
        } catch (\Throwable $e) { return response()->json(['ok'=>false,'message'=>'Connection failed: '.$e->getMessage()],422); }
    }
    // Jalankan instalasi: tulis .env, migrasi, seed, admin, kunci installer.
    public function store(Request $r) {
        $r->merge(['admin_password'=>trim((string)$r->input('admin_password')),'admin_password_confirmation'=>trim((string)$r->input('admin_password_confirmation'))]);
        $data = $r->validate([
            'db_host'=>'required|string','db_port'=>'required|integer','db_database'=>'required|string','db_username'=>'required|string','db_password'=>'nullable|string',
            'site_name'=>'required|string|max:80','timezone'=>'nullable|string|max:60',
            'admin_name'=>'required|string|max:80','admin_username'=>'required|string|max:40|regex:/^[A-Za-z0-9_]+$/',
            'admin_email'=>'required|email|max:160',
            'admin_password'=>AuthController::passwordRules(),'admin_password_confirmation'=>'required|same:admin_password',
            'bunny_api_key'=>'nullable|string|max:200','bunny_library_id'=>'nullable|string|max:60','bunny_cdn_host'=>'nullable|string|max:160',
            'seed_dummy'=>'nullable|boolean',
        ],['admin_password.regex'=>'Password must contain an uppercase letter, a number, and a symbol.']);
        // Uji koneksi dulu sebelum menulis apa pun.
        try { new \PDO("mysql:host={$data['db_host']};port={$data['db_port']};dbname={$data['db_database']}",$data['db_username'],$data['db_password']??'',[\PDO::ATTR_TIMEOUT=>5]); }
        catch (\Throwable $e) { return back()->withErrors(['db_host'=>'Database connection failed: '.$e->getMessage()])->withInput(); }
        // Tulis berkas .env. File tersembunyi (.env.example) sering tidak ikut
        // terekstrak di file manager shared hosting, jadi siapkan template bawaan.
        $env = file_exists(base_path('.env.example')) ? (string)file_get_contents(base_path('.env.example'))
            : (file_exists(base_path('.env')) ? (string)file_get_contents(base_path('.env'))
            : "APP_NAME=StreamVid\nAPP_ENV=production\nAPP_KEY=\nAPP_DEBUG=false\nAPP_URL=http://localhost\n"
              ."LOG_CHANNEL=stack\nLOG_LEVEL=error\nDB_CONNECTION=mysql\nSESSION_DRIVER=file\nSESSION_LIFETIME=120\n"
              ."BROADCAST_CONNECTION=log\nFILESYSTEM_DISK=local\nQUEUE_CONNECTION=database\nCACHE_STORE=file\nMAIL_MAILER=log\n");
        $set = function($key,$value) use (&$env) {
            $value = '"'.str_replace('"','\\"',(string)$value).'"';
            // Callback agar tanda $ di password database tidak ditafsir preg_replace.
            $env = preg_match("/^{$key}=.*/m",$env)
                ? preg_replace_callback("/^{$key}=.*/m",fn() => "{$key}={$value}",$env)
                : $env."\n{$key}={$value}\n";
        };
        $set('APP_NAME',$data['site_name']); $set('APP_ENV','production'); $set('APP_DEBUG','false');
        $set('APP_URL',url('/')); $set('DB_CONNECTION','mysql'); $set('DB_HOST',$data['db_host']);
        $set('DB_PORT',$data['db_port']); $set('DB_DATABASE',$data['db_database']);
        $set('DB_USERNAME',$data['db_username']); $set('DB_PASSWORD',$data['db_password']??'');
        $set('SESSION_DRIVER','file'); $set('CACHE_STORE','file'); $set('QUEUE_CONNECTION','database');
        // Buat APP_KEY sendiri agar tidak bergantung proses artisan yang sama.
        $appKey = 'base64:'.base64_encode(random_bytes(32));
        $env = preg_match('/^APP_KEY=.*/m',$env) ? preg_replace('/^APP_KEY=.*/m','APP_KEY='.$appKey,$env) : $env."\nAPP_KEY={$appKey}\n";
        file_put_contents(base_path('.env'),$env);
        // Buang cache bootstrap lama agar .env/config baru terbaca request berikutnya.
        foreach (glob(base_path('bootstrap/cache/*.php')) ?: [] as $cacheFile) @unlink($cacheFile);
        config(['app.key'=>$appKey]);
        // Arahkan koneksi runtime ke database baru lalu migrasi.
        config(['database.default'=>'mysql','database.connections.mysql.host'=>$data['db_host'],
            'database.connections.mysql.port'=>$data['db_port'],'database.connections.mysql.database'=>$data['db_database'],
            'database.connections.mysql.username'=>$data['db_username'],'database.connections.mysql.password'=>$data['db_password']??'']);
        DB::purge('mysql');
        Artisan::call('migrate',['--force'=>true]);
        // Buat akun admin pertama dulu, supaya video dummy jadi miliknya
        // (seeder tidak membuat akun admin berpassword tetap).
        $admin = \App\Models\User::updateOrCreate(['email'=>$data['admin_email']],[
            'name'=>$data['admin_name'],'username'=>$data['admin_username'],
            'password'=>Hash::make($data['admin_password']),'role'=>'admin','terms_accepted_at'=>now()]);
        // Seed kategori/artist/tag awal (+ dummy bila dipilih).
        (new \Database\Seeders\DatabaseSeeder())->run(seedDummy: $r->boolean('seed_dummy'), owner: $admin);
        \App\Models\Setting::setValue('site_name',$data['site_name']);
        if (!empty($data['bunny_api_key'])) \App\Models\Setting::setValue('bunny_api_key',$data['bunny_api_key'],true);
        if (!empty($data['bunny_library_id'])) \App\Models\Setting::setValue('bunny_library_id',$data['bunny_library_id']);
        if (!empty($data['bunny_cdn_host'])) \App\Models\Setting::setValue('bunny_cdn_host',$data['bunny_cdn_host']);
        // Upload publik langsung ke public/storage (lihat config/filesystems),
        // jadi tidak perlu symlink. Cukup pastikan foldernya ada.
        foreach (['videos','thumbnails','avatars','banners','artists','categories'] as $dir) {
            if (!is_dir(public_path('storage/'.$dir))) @mkdir(public_path('storage/'.$dir),0775,true);
        }
        file_put_contents(storage_path('installed.lock'),now()->toDateTimeString());
        return redirect('/install/done');
    }
    // Halaman selesai instalasi.
    public function done() { return view('install-done'); }
}
