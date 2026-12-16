<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
// Playlist pribadi pengguna: kumpulan video pilihan.
class Playlist extends Model {
 protected $guarded=[];
 // Pemilik playlist.
 public function user(){return $this->belongsTo(User::class);}
 // Video di playlist, urut waktu ditambahkan.
 public function videos(){return $this->belongsToMany(Video::class,'playlist_video')->withPivot('sort_order')->withTimestamps()->orderBy('playlist_video.sort_order');}
}
