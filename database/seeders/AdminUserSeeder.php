<?php
namespace Database\Seeders;
use App\Models\User;
use Illuminate\Database\Seeder;
class AdminUserSeeder extends Seeder {
 public function run():void {
  User::updateOrCreate(['email'=>'admin@gmail.com'],['name'=>'Admin','password'=>'12345678','is_admin'=>true,'email_verified_at'=>now()]);
 }
}
