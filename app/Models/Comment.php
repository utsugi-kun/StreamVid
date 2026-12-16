<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
// Model komentar berbalas satu level.
class Comment extends Model { protected $guarded=[]; protected $casts=['banned_at'=>'datetime'];
 // Penulis komentar.
 public function user(){return $this->belongsTo(User::class);}
 // Video yang dikomentari.
 public function video(){return $this->belongsTo(Video::class);}
 // Apakah komentar ini di-banned moderator.
 public function isBanned(){return !empty($this->banned_at);}
 // Moderator yang memban komentar ini (bila ada).
 public function bannedBy(){return $this->belongsTo(User::class,'banned_by');}
 // Balasan komentar ini.
 public function replies(){return $this->hasMany(Comment::class,'parent_id')->oldest();} }
