<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
// Vote like/dislike per user per video.
class VideoVote extends Model { protected $guarded=[]; protected $primaryKey=null; public $incrementing=false; }
