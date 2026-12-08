<?php

namespace App\Console\Commands;

use App\Domains\Donations\UseCases\ExpireDonorPerks;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('donor-perks:expire')]
final class ExpireDonorPerksCommand extends Command
{
    public function handle(ExpireDonorPerks $expireDonorPerks): int
    {
        $expireDonorPerks->execute();

        return self::SUCCESS;
    }
}
