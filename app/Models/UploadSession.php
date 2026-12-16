<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
// Sesi upload per potongan sebelum detail disubmit.
class UploadSession extends Model { protected $guarded=[]; protected $casts=['expires_at'=>'datetime'];
 // Pemilik sesi upload.
 public function user(){return $this->belongsTo(User::class);} }
