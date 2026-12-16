<?php
namespace App\Support;
use App\Models\AppNotification;
use App\Models\User;
use App\Models\Video;

// Pembantu pengiriman notifikasi lonceng.
class Notify {
    // Kirim satu notifikasi ke pengguna.
    public static function send($userId, $type, $title, $body = null, $url = null): void {
        if (!$userId) return;
        AppNotification::create(['user_id'=>$userId,'type'=>$type,'title'=>$title,'body'=>$body,'url'=>$url]);
    }
    // Notifikasi ke semua admin.
    public static function admins($type,$title,$body=null,$url=null,$exceptId=null): void {
        foreach (User::where('role','admin')->pluck('id') as $id) if ($id !== $exceptId) self::send($id,$type,$title,$body,$url);
    }
    // Notifikasi subscriber artist saat video baru tayang.
    public static function artistSubscribers(Video $video, $onlyArtistIds = null): void {
        $artists = $video->artists()->with('subscribers')->get();
        $sent = [];
        foreach ($artists as $artist) {
            if ($onlyArtistIds !== null && !in_array($artist->id, $onlyArtistIds)) continue;
            foreach ($artist->subscribers as $sub) {
                if ($sub->id === $video->user_id || isset($sent[$sub->id])) continue;
                $sent[$sub->id] = true;
                self::send($sub->id,'artist_video','New video from '.$artist->name,$video->title,url('/watch/'.$video->slug));
            }
        }
    }
}
