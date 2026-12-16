<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
// Model kategori video dengan foto icon.
class Category extends Model {
 protected $guarded=[];
 // Video dalam kategori ini.
 public function videos(){return $this->belongsToMany(Video::class,'category_video')->withPivot('sort_order');}
 // Foto efektif: custom admin, atau thumbnail video tayang terlaris.
 public function effectivePhotoUrl(){
   if($this->photo_path) return \App\Support\ImageStore::url($this->photo_path);
   $v=$this->videos()->where('status','published')
     ->where(fn($q)=>$q->whereNotNull('thumbnail_path')->orWhereNotNull('auto_thumbnail_url')->orWhereNotNull('bunny_video_id'))
     ->where(fn($q)=>$q->whereNull('thumbnail_mode')->orWhere('thumbnail_mode','!=','gradient'))
     ->orderByDesc('views_count')->first();
   return $v?->thumbnail_url;
 }
}
