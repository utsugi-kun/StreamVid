<?php
namespace App\Models;
use Illuminate\Foundation\Auth\User as Authenticatable;
// Model pengguna StreamVid.
class User extends Authenticatable {
 protected $guarded=[]; protected $hidden=['password','remember_token'];
 protected $casts=['email_verified_at'=>'datetime','password'=>'hashed','terms_accepted_at'=>'datetime','banned_at'=>'datetime'];
 // Apakah pengguna ini admin (bisa semua role).
 public function isAdmin(){return $this->role==='admin';}
 // Moderator: ban user/komentar + moderasi komentar. Admin termasuk.
 public function isModerator(){return in_array($this->role,['moderator','admin'],true);}
 // Reviewer: edit/tambah tag video yang sudah diupload. Admin termasuk.
 public function isReviewer(){return in_array($this->role,['reviewer','admin'],true);}
 // Staff dashboard: admin, moderator, atau reviewer.
 public function isStaff(){return in_array($this->role,['admin','moderator','reviewer'],true);}
 // Apakah akun ini sedang di-banned moderator.
 public function isBanned(){return !empty($this->banned_at);}
 // Label role untuk badge (null untuk user biasa).
 public function roleLabel(){return ['admin'=>'Admin','moderator'=>'Moderator','reviewer'=>'Reviewer'][$this->role] ?? null;}
 // Moderator yang memban user ini (bila ada).
 public function bannedBy(){return $this->belongsTo(User::class,'banned_by');}
 // Video yang diupload pengguna.
 public function videos(){return $this->hasMany(Video::class)->latest();}
 // Playlist pribadi pengguna.
 public function playlists(){return $this->hasMany(Playlist::class)->latest();}
 // Video favorit pengguna.
 public function favourites(){return $this->belongsToMany(Video::class,'favourites')->withTimestamps();}
 // Tag yang di-exclude user (privat): video bertag ini disembunyikan
 // dari homepage/grid/search/related user tsb. Mulai kosong; data
 // favorite tags lama (tag_user) sengaja tidak dikonversi.
 public function excludedTags(){return $this->belongsToMany(Tag::class,'excluded_tag_user');}
 // Relasi lama, tidak dipakai lagi (data dibiarkan, tidak dikonversi).
 public function favoriteTags(){return $this->belongsToMany(Tag::class,'tag_user');}
 // Artist yang di-subscribe.
 public function subscriptions(){return $this->belongsToMany(Artist::class,'artist_subscriptions')->withTimestamps();}
 // Notifikasi lonceng.
 public function notifications(){return $this->hasMany(AppNotification::class)->latest();}
 // URL avatar.
 public function getAvatarUrlAttribute(){return $this->avatar_path?asset('storage/'.$this->avatar_path):null;}
 // URL banner profil.
 public function getBannerUrlAttribute(){return $this->banner_path?asset('storage/'.$this->banner_path):null;}
}
