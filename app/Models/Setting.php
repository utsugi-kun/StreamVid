<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Crypt;
// Pengaturan admin, nilai sensitif terenkripsi.
class Setting extends Model { protected $guarded=[]; protected $primaryKey='key'; public $incrementing=false; protected $keyType='string';
 // Ambil nilai pengaturan (dekripsi bila perlu).
 public static function getValue($key,$default=null){ $s=self::find($key); if(!$s||$s->value===null) return $default; try{return $s->is_encrypted?Crypt::decryptString($s->value):$s->value;}catch(\Throwable $e){return $default;} }
 // Simpan nilai pengaturan.
 public static function setValue($key,$value,$encrypted=false){ self::updateOrCreate(['key'=>$key],['value'=>$value===null?null:($encrypted?Crypt::encryptString($value):$value),'is_encrypted'=>$encrypted]); }
}
