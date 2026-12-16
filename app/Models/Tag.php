<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
// Model tag bebas isi.
class Tag extends Model { protected $guarded=[];
 // Video bertag ini.
 public function videos(){return $this->belongsToMany(Video::class,'tag_video')->withPivot('sort_order');} }
