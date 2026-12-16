<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
// Model video utama.
class Video extends Model {
 protected $guarded=[];
 protected $casts=['pending_edit'=>'array','published_at'=>'datetime'];
 // Pengunggah video.
 public function user(){return $this->belongsTo(User::class);}
 // Artist-artist video (maks 10).
 public function artists(){return $this->belongsToMany(Artist::class,'artist_video')->withPivot('sort_order')->orderBy('artist_video.sort_order');}
 // Kategori-kategori video (maks 10).
 public function categories(){return $this->belongsToMany(Category::class,'category_video')->withPivot('sort_order')->orderBy('category_video.sort_order');}
 // Tag-tag video.
 public function tags(){return $this->belongsToMany(Tag::class,'tag_video')->withPivot('sort_order')->orderBy('tag_video.sort_order');}
 // Playlist yang memuat video ini.
 public function playlists(){return $this->belongsToMany(Playlist::class,'playlist_video');}
 // Komentar video.
 public function comments(){return $this->hasMany(Comment::class)->latest();}
 // Vote like/dislike.
 public function votes(){return $this->hasMany(VideoVote::class);}
 // Rating bintang.
 public function ratings(){return $this->hasMany(Rating::class);}
 // Hanya video tayang publik.
 public function scopePublished($q){return $q->where('status','published');}
 // Persen like dari vote, null bila belum ada vote.
 public function likePercent(){ $total=$this->votes_count??$this->votes()->count(); if(!$total) return null; $likes=$this->likes_count??$this->votes()->where('value','like')->count(); return (int)round($likes*100/$total); }
 // URL thumbnail efektif: manual menang, lalu thumbnail otomatis Bunny,
 // lalu pola thumbnail Bunny dari guid. Mode Gradient = tanpa thumbnail
 // (kartu memakai placeholder gradien + judul).
 public function getThumbnailUrlAttribute(){
   if(($this->thumbnail_mode??null)==='gradient') return null;
   if($this->thumbnail_path) return str_starts_with($this->thumbnail_path,'http')?$this->thumbnail_path:asset('storage/'.$this->thumbnail_path);
   if(!empty($this->auto_thumbnail_url)) return $this->auto_thumbnail_url;
   if(!empty($this->bunny_video_id)) return \App\Support\Bunny::thumbnailUrl($this->bunny_video_id);
   return null;
 }
 // Apakah video ini masih perlu thumbnail otomatis (panel massal)?
 // Video lama mode-nya null (belum pernah memilih) = perlu; mode gradient
 // dan upload adalah pilihan user, tidak boleh ditimpa. Yang sudah punya
 // thumbnail manual/frame/auto Bunny juga dilewati.
 public function needsAutoThumbnail(): bool {
   if (in_array($this->thumbnail_mode,['gradient','upload'],true)) return false;
   if (!empty($this->thumbnail_path) || !empty($this->auto_thumbnail_url)) return false;
   return !empty($this->bunny_video_id) || !empty($this->video_path) || !empty($this->external_url);
 }
 // Query video yang masih perlu thumbnail otomatis (sejalan di atas).
 public function scopeMissingAutoThumbnail($q){
   return $q->where(fn($w)=>$w->whereNull('thumbnail_path')->orWhere('thumbnail_path',''))
     ->where(fn($w)=>$w->whereNull('auto_thumbnail_url')->orWhere('auto_thumbnail_url',''))
     ->where(fn($w)=>$w->whereNull('thumbnail_mode')->orWhere('thumbnail_mode','auto'))
     ->where(fn($w)=>$w->whereNotNull('bunny_video_id')->orWhereNotNull('video_path')->orWhereNotNull('external_url'));
 }
 // Data ringkas kandidat panel massal untuk JS penangkap frame.
 public function autoThumbnailCandidate(): array {
   return ['id'=>$this->id,'title'=>$this->title,'bunny'=>!empty($this->bunny_video_id),
     'url'=>!empty($this->bunny_video_id) ? null : $this->play_url];
 }
 // URL putar lokal/eksternal.
 public function getPlayUrlAttribute(){return $this->video_path?asset('storage/'.$this->video_path):$this->external_url;}
 // Pilihan kualitas untuk popup Download. Bunny: MP4 rendisi transcode
 // (240p-1080p, hanya yang tidak melebihi tinggi sumber DAN file-nya
 // terverifikasi ada di CDN); bila tidak ada rendisi MP4, file
 // original Bunny dicek dan ditawarkan sebagai Original bila CDN
 // mengizinkannya. Lokal/URL eksternal: satu pilihan Original.
 // Bila MP4/original tidak ada, rendisi HLS ditawarkan sebagai
 // download .ts (segmen digabung di browser). Ukuran Bunny hanya
 // perkiraan dari bitrate lazim x durasi, jadi
 // dilabeli "≈". Bila tidak ada yang bisa diunduh, 'unavailable'
 // berisi pesan untuk popup: langkah perbaikan lengkap untuk admin,
 // kalimat sederhana untuk user biasa/tamu.
 public function downloadOptions(bool $forAdmin = false): array {
   $fmtSize = function ($bytes) {
     if (!$bytes) return null;
     if ($bytes >= 1073741824) return number_format($bytes/1073741824,1).' GB';
     if ($bytes >= 1048576) return number_format($bytes/1048576,1).' MB';
     return max(1,(int)round($bytes/1024)).' KB';
   };
   if (!empty($this->bunny_video_id)) {
     if (($this->bunny_status ?? null) === 'processing')
       return ['options'=>[],'unavailable'=>'This video is still processing on Bunny. Downloads will be available once encoding finishes.'];
     if (($this->bunny_status ?? null) === 'failed')
       return ['options'=>[],'unavailable'=>'Encoding failed on Bunny, so this video cannot be downloaded.'];
     if (!\App\Support\Bunny::cdnHostEffective())
       return ['options'=>[],'unavailable'=>'Download is not available yet: Bunny is not configured on this site.'];
     // Tinggi sumber belum diketahui (metadata lama): kandidat sampai
     // 720p, sama seperti perilaku download sebelumnya. Kandidat lalu
     // diverifikasi HEAD ke CDN Bunny (cache): resolusi yang file
     // MP4-nya tidak ada TIDAK ditampilkan sama sekali di popup.
     $sourceHeight = (int)($this->height ?? 0) ?: 720;
     $bitrates = [1080=>5.5,720=>2.8,480=>1.4,360=>0.8,240=>0.4]; // Mbps perkiraan
     $candidates = array_values(array_filter(array_keys($bitrates),fn($h)=>$h <= $sourceHeight));
     if (!$candidates) $candidates = [240];
     $check = \App\Support\Bunny::availableMp4Renditions($this->bunny_video_id,$candidates);
     if (!$check['sizes']) {
       // Video lama yang diupload sebelum MP4 Fallback aktif tidak
       // punya play_{tinggi}p.mp4; file originalnya mungkin masih ada.
       $original = \App\Support\Bunny::availableOriginal($this->bunny_video_id);
       if ($original['available']) {
         $ext = match (strtolower(trim(explode(';',(string)($original['contentType'] ?? ''))[0]))) {
           'video/quicktime'=>'mov','video/webm'=>'webm','video/x-matroska'=>'mkv',
           'video/x-msvideo'=>'avi',default=>'mp4'};
         $detail = 'Original file';
         if ($this->height) $detail .= ' · '.(int)$this->height.'p';
         if ($original['size']) $detail .= ' · '.$fmtSize($original['size']);
         return ['options'=>[['quality'=>'original','label'=>'Original','detail'=>$detail,'ext'=>$ext]],
           'unavailable'=>null];
       }
       // Cadangan terakhir yang benar-benar bisa: rendisi HLS yang
       // sama dengan playback. Segmennya diambil lewat proxy situs
       // ini dan digabung di browser menjadi file .ts. MP4/original
       // di atas tetap diutamakan bila tersedia.
       $hls = \App\Support\Bunny::hlsRenditions($this->bunny_video_id);
       if ($hls['renditions']) {
         $options = [];
         foreach ($hls['renditions'] as $height=>$info) {
           // Hanya rendisi yang segmennya benar-benar bisa digabung
           // (bukan terenkripsi/byte-range/rusak) yang ditawarkan.
           if (!\App\Support\Bunny::hlsSegments($this->bunny_video_id,$height)['segments']) continue;
           $detail = 'TS file';
           if (!empty($info['bandwidth']) && $this->duration_seconds)
             $detail .= ' · ≈ '.$fmtSize($info['bandwidth']/8*(int)$this->duration_seconds);
           $options[] = ['quality'=>'hls-'.$height,'label'=>$height.'p · HLS',
             'detail'=>$detail,'format'=>'hls','height'=>$height];
         }
         if ($options) return ['options'=>$options,'unavailable'=>null,
           'note'=>'This video downloads as a .ts file (joined from the streaming segments). '
             .'It plays in VLC and most phone video players.'];
       }
       if ($check['error'] || $original['error'])
         return ['options'=>[],'unavailable'=>'Download could not be verified right now. Please try again in a moment.'];
       // Diagnostik admin: status HTTP asli dari CDN Bunny agar popup
       // kosong tidak diam-diam (403 = referrer-whitelist/token).
       $diag = '';
       if ($forAdmin) {
         $parts = [];
         if (!empty($hls['status'])) $parts[] = 'HLS playlist HTTP '.$hls['status'];
         $mp4Statuses = array_unique(array_values($check['statuses'] ?? []));
         if ($mp4Statuses) $parts[] = 'MP4 check HTTP '.implode('/', $mp4Statuses);
         if (!empty($original['status'])) $parts[] = 'original HTTP '.$original['status'];
         if ($parts) $diag = ' (Diagnostic: '.implode(', ', $parts)
           .' from the Bunny CDN with Referer '.\App\Support\Bunny::siteReferer()
           .'. HTTP 403 usually means Bunny Security: make sure Allowed domains includes this site, '
           .'Token Authentication is off, and Block Direct URL File Access is off.)';
       }
       return ['options'=>[],'unavailable'=>($forAdmin
         ? 'Download is not available for this video yet. To fix it: open Bunny Dashboard → Stream → your library → Encoding, '
           .'turn on MP4 Fallback and Keep original files, then come back to Admin → Bunny API and click “Re-encode videos” '
           .'so Bunny creates the MP4 files for existing videos. Re-encoding only works if the original file was kept when '
           .'this video was uploaded; otherwise the video must be uploaded again.'
         : 'Download is not available for this video yet.').$diag];
     }
     $options = [];
     foreach ($check['sizes'] as $height=>$size) {
       $detail = 'MP4';
       // Ukuran asli dari Content-Length CDN; perkiraan hanya cadangan.
       if ($size) $detail .= ' · '.$fmtSize($size);
       elseif ($this->duration_seconds) $detail .= ' · ≈ '.$fmtSize($bitrates[$height]*1000000/8*(int)$this->duration_seconds);
       $options[] = ['quality'=>(string)$height,'label'=>$height.'p','detail'=>$detail];
     }
     return ['options'=>$options,'unavailable'=>null];
   }
   if (!empty($this->video_path)) {
     $path = public_path('storage/'.$this->video_path);
     if (is_file($path)) {
       $detail = strtoupper(pathinfo($path,PATHINFO_EXTENSION) ?: 'MP4');
       if ($this->height) $detail .= ' · '.(int)$this->height.'p';
       $detail .= ' · '.$fmtSize(filesize($path));
       return ['options'=>[['quality'=>'original','label'=>'Original','detail'=>$detail]],'unavailable'=>null];
     }
     return ['options'=>[],'unavailable'=>'Download is not available: the video file is missing on the server.'];
   }
   if (!empty($this->external_url)) {
     if (preg_match('/\.m3u8($|\?)/i',$this->external_url))
       return ['options'=>[],'unavailable'=>'Download is not available for streaming (HLS) videos.'];
     return ['options'=>[['quality'=>'original','label'=>'Original','detail'=>'From the original source']],'unavailable'=>null];
   }
   return ['options'=>[],'unavailable'=>'Download is not available for this video.'];
 }
 // Durasi format m:ss.
 public function durationLabel(){ if(!$this->duration_seconds) return ''; $m=intdiv($this->duration_seconds,60); $s=$this->duration_seconds%60; return $m.':'.str_pad($s,2,'0',STR_PAD_LEFT); }
}
