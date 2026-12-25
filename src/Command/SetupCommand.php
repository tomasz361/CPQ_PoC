<?php

namespace App\Command;

use App\Quote\QuoteStore;
use App\Quote\Schema;
use Doctrine\DBAL\Connection;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand('app:setup', 'Creates the quote table and, if it is empty, two sample quotes')]
final readonly class SetupCommand
{
    public function __construct(private Connection $db, private QuoteStore $quotes)
    {
    }

    public function __invoke(SymfonyStyle $io): int
    {
        Schema::create($this->db);
        if (!$this->quotes->latest(1)) {
            $pick = fn (string $s) => array_combine(['size', 'flux', 'cct', 'cri', 'optic', 'control', 'ip', 'trim', 'finish', 'emergency'], explode(' ', $s));
            $this->quotes->save(['customer' => 'Example Hotels Ltd', 'project' => 'Lobby refurbishment', 'quantity' => 48, 'discount_bp' => 500, 'selections' => $pick('D95 F12 K27 R90 B36 DA IP44 FIX BRS NOE')], 'sales');
            $this->quotes->save(['customer' => 'Sample Offices plc', 'project' => 'Second floor', 'quantity' => 120, 'selections' => $pick('D150 F20 K40 R80 B60 DA IP20 FIX WHT E3H')], 'sales');
        }
        $io->success('Ready.');

        return Command::SUCCESS;
    }
}
