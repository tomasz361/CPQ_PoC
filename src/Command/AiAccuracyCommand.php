<?php

namespace App\Command;

use App\Ai\InterpreterFactory;
use App\Ai\SuggestionFilter;
use App\Cpq\CatalogueSource;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Yaml\Yaml;

#[AsCommand('app:ai-accuracy', 'Runs the sample requests through the current interpreter. With an AI key set, this makes paid API calls')]
final readonly class AiAccuracyCommand
{
    public function __construct(private InterpreterFactory $factory, private SuggestionFilter $filter, private CatalogueSource $source, #[Autowire('%kernel.project_dir%')] private string $dir)
    {
    }

    public function __invoke(SymfonyStyle $io): int
    {
        $c = $this->source->load();
        $interpreter = $this->factory->create();
        $passed = 0;
        $cases = Yaml::parseFile("$this->dir/tests/ai/requests.yaml");
        foreach ($cases as $case) {
            $got = $this->filter->filter($interpreter->interpret($case['request'], $c), $case['request'], $c);
            $actual = array_filter(array_column($got['choices'], 'option', 'group') + ['quantity' => $got['quantity'], 'ral_code' => $got['ral_code']], fn ($v) => null !== $v);
            $expected = $case['expect'];
            ksort($actual);
            ksort($expected);
            $ok = $actual === $expected;
            $passed += (int) $ok;
            $io->writeln(($ok ? '<info>pass</info> ' : '<error>FAIL</error> ').$case['request']);
            $ok || $io->writeln('     expected '.json_encode($expected).PHP_EOL.'     got      '.json_encode($actual));
        }
        $io->writeln(sprintf('%s: %d of %d requests read exactly as expected.', $interpreter->name(), $passed, count($cases)));

        return $passed === count($cases) ? Command::SUCCESS : Command::FAILURE;
    }
}
