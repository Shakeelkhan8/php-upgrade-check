<?php
namespace App\Models;
class Order
{
    use \Illuminate\Database\Eloquent\Concerns\HasUuids;
    public function notify(User $u = null): void {}
}
