<?php

namespace App\Ai\Testing;

use App\Ai\AiResult;
use App\Ai\Contracts\AiTransport;
use RuntimeException;

/** Scripted transport: queue results or exceptions in call order. */
final class FakeTransport implements AiTransport
{
    /** @var list<array{provider:string,model:string,system:string,prompt:string,temperature:float,maxTokens:int}> */
    public array $calls = [];

    /** @param list<AiResult|\Throwable> $script */
    public function __construct(private array $script = []) {}

    public function generate(string $provider, string $model, string $system, string $prompt, float $temperature, int $maxTokens): AiResult
    {
        $this->calls[] = compact('provider', 'model', 'system', 'prompt', 'temperature', 'maxTokens');
        $next = array_shift($this->script) ?? new AiResult('fake', $provider, $model, 10, 5);

        if ($next instanceof \Throwable) {
            throw $next;
        }

        return $next instanceof AiResult ? $next : throw new RuntimeException('Bad script entry.');
    }
}
