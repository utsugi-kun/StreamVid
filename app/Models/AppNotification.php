<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
// Notifikasi lonceng dalam situs.
class AppNotification extends Model { protected $guarded=[]; protected $casts=['read_at'=>'datetime'];
 // Penerima notifikasi.
 public function user(){return $this->belongsTo(User::class);} }
