<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
// Model artist pembuat video.
class Artist extends Model {
 protected $guarded=[];
 // Video milik artist ini.
 public function videos(){return $this->belongsToMany(Video::class,'artist_video')->withPivot('sort_order');}
 // Pengguna yang subscribe artist ini.
 public function subscribers(){return $this->belongsToMany(User::class,'artist_subscriptions')->withTimestamps();}
 // URL foto profil atau null.
 public function getPhotoUrlAttribute(){return $this->photo_path?asset('storage/'.$this->photo_path):null;}
 // Huruf pertama nama artist untuk auto thumbnail.
 public function initial(){ $n=trim((string)$this->name); return $n!==''?mb_strtoupper(mb_substr($n,0,1)):'?'; }
 // Warna auto thumbnail: acak tampak, tapi stabil per artist (hash id/nama).
 public function avatarColor(){
  $palette=['#b91c1c','#c2410c','#b45309','#a16207','#15803d','#0f766e','#0369a1','#1d4ed8','#4338ca','#6d28d9','#a21caf','#be185d','#9f1239','#065f46','#155e75','#3730a3'];
  $key=$this->id?('artist-'.$this->id):mb_strtolower(trim((string)$this->name));
  return $palette[crc32($key)%count($palette)];
 }
}
