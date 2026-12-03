<?php

namespace App\Ai\Testing;

use App\Ai\AiImage;
use App\Ai\AiResult;
use App\Ai\Contracts\AiTransport;
use RuntimeException;

/** Scripted transport: queue results or exceptions in call order. */
final class FakeTransport implements AiTransport
{
    /** @var list<array{provider:string,model:string,system:string,prompt:string,temperature:float,maxTokens:int,images:list<AiImage>,apiKey?:?string}> */
    public array $calls = [];

    /** @param list<AiResult|\Throwable> $script */
    public function __construct(private array $script = []) {}

    public function generate(string $provider, string $model, string $system, string $prompt, float $temperature, int $maxTokens, ?string $apiKey = null): AiResult
    {
        return $this->next(compact('provider', 'model', 'system', 'prompt', 'temperature', 'maxTokens', 'apiKey') + ['images' => []]);
    }

    public function generateWithImages(string $provider, string $model, string $system, string $prompt, array $images, float $temperature, int $maxTokens, ?string $apiKey = null): AiResult
    {
        return $this->next(compact('provider', 'model', 'system', 'prompt', 'images', 'temperature', 'maxTokens', 'apiKey'));
    }

    /** @param array{provider:string,model:string,system:string,prompt:string,temperature:float,maxTokens:int,images:list<AiImage>} $call */
    private function next(array $call): AiResult
    {
        ['provider' => $provider, 'model' => $model] = $call;
        $this->calls[] = $call;
        $next = array_shift($this->script) ?? new AiResult('fake', $provider, $model, 10, 5);

        if ($next instanceof \Throwable) {
            throw $next;
        }

        return $next instanceof AiResult ? $next : throw new RuntimeException('Bad script entry.');
    }
}
