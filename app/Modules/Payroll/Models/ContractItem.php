<?php

namespace App\Modules\Payroll\Models;

use Illuminate\Database\Eloquent\Model;

class ContractItem extends Model
{
    protected $table = 'payroll_contract_items';

    protected $fillable = ['contract_id', 'type', 'title', 'amount'];

    protected function casts(): array
    {
        return ['amount' => 'integer'];
    }
}
