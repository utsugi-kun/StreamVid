<?php
namespace App\Http\Middleware;
// Kompatibilitas: gerbang dashboard sekarang StaffOnly (admin/moderator/
// reviewer); hak per halaman ditegakkan di AdminController.
class AdminOnly extends StaffOnly {}
