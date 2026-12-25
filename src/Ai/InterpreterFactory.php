<?php

namespace App\Ai;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

final readonly class InterpreterFactory
{
    public function __construct(
        #[Autowire(env: 'AI_PROVIDER')] private string $provider,
        #[Autowire(env: 'ANTHROPIC_API_KEY')] private string $key,
        #[Autowire(env: 'ANTHROPIC_MODEL')] private string $model,
    ) {
    }

    public function create(): RequestInterpreter
    {
        return match ($this->provider) {
            'auto' => '' === $this->key ? new OfflineInterpreter() : new ClaudeInterpreter($this->key, $this->model),
            'claude' => new ClaudeInterpreter($this->key, $this->model),
            'offline' => new OfflineInterpreter(),
            default => throw new \LogicException('AI_PROVIDER must be auto, claude or offline.'),
        };
    }
}
