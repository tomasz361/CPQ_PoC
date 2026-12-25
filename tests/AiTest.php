<?php

namespace App\Tests;

use App\Ai\{ClaudeInterpreter, InterpreterUnavailable, OfflineInterpreter, SuggestionFilter};
use GuzzleHttp\{Client, HandlerStack, Middleware};
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

/** Claude is replaced by canned replies here, so these tests check our handling, not the model's accuracy. */
final class AiTest extends TestCase
{
    private array $sent = [];

    private function claude(array $answer, string $stop = 'end_turn', int $status = 200): ClaudeInterpreter
    {
        $body = 200 === $status
            ? ['id' => 'msg_1', 'type' => 'message', 'role' => 'assistant', 'model' => 'claude-opus-5-6', 'content' => [['type' => 'text', 'text' => json_encode($answer)]], 'stop_reason' => $stop, 'stop_sequence' => null, 'usage' => ['input_tokens' => 1, 'output_tokens' => 1]]
            : ['type' => 'error', 'error' => ['type' => 'authentication_error', 'message' => 'no']];
        $stack = HandlerStack::create(new MockHandler([new Response($status, ['Content-Type' => 'application/json'], json_encode($body))]));
        $stack->push(Middleware::history($this->sent));

        return new ClaudeInterpreter('test-key', 'claude-opus-5-6', new Client(['handler' => $stack, 'http_errors' => false]));
    }

    public function testRequestHoldsNoCostsPartsOrRules(): void
    {
        $c = Fixtures::catalogue();
        $this->claude(['choices' => [], 'quantity' => null, 'ral_code' => null, 'unmatched' => []])->interpret('black please', $c);
        $body = (string) $this->sent[0]['request']->getBody();
        self::assertStringContainsString('black please', $body);
        foreach (['cost', 'margin', 'pence', 'HSG-', 'DRV-', 'max_power', 'labour', 'can only cool'] as $word) {
            self::assertStringNotContainsStringIgnoringCase($word, $body);
        }
        self::assertSame('low', json_decode($body, true)['output_config']['effort']);
    }

    public function testInventedAnswersAreDropped(): void
    {
        $c = Fixtures::catalogue();
        $request = '40 black downlights, 95mm';
        $raw = $this->claude([
            'choices' => [
                ['group' => 'finish', 'option' => 'BLK', 'quote' => 'black'],
                ['group' => 'size', 'option' => 'D200', 'quote' => '95mm'],            // no such option
                ['group' => 'size', 'option' => 'BLK', 'quote' => 'black'],            // option from another group
                ['group' => 'control', 'option' => 'DA', 'quote' => 'DALI dimming'],   // never said
                ['group' => 'optic', 'option' => 'B36', 'quote' => ' '],               // no evidence
            ],
            'quantity' => 400, 'ral_code' => 'RAL 7016', 'unmatched' => ['gold plating'],
        ])->interpret($request, $c);
        $got = new SuggestionFilter()->filter($raw, $request, $c);
        self::assertSame(['finish' => 'BLK'], array_column($got['choices'], 'option', 'group'));
        self::assertSame([null, null, []], [$got['quantity'], $got['ral_code'], $got['unmatched']]);
    }

    public static function failures(): iterable
    {
        yield 'refusal' => ['refusal', 200];
        yield 'cut off' => ['max_tokens', 200];
        yield 'schema failure' => ['schema_enforcement_failed', 200];
        yield 'bad key' => ['end_turn', 401];
    }

    #[DataProvider('failures')]
    public function testFailuresGiveAPlainMessage(string $stop, int $status): void
    {
        $this->expectException(InterpreterUnavailable::class);
        $this->claude(['choices' => []], $stop, $status)->interpret('x', Fixtures::catalogue());
    }

    public static function requests(): iterable
    {
        foreach (Yaml::parseFile(__DIR__.'/ai/requests.yaml') as $case) {
            yield $case['request'] => [$case['request'], $case['expect']];
        }
    }

    #[DataProvider('requests')]
    public function testOfflineReadsTheSampleRequests(string $request, array $expected): void
    {
        $c = Fixtures::catalogue();
        $got = new SuggestionFilter()->filter(new OfflineInterpreter()->interpret($request, $c), $request, $c);
        $actual = array_filter(array_column($got['choices'], 'option', 'group') + ['quantity' => $got['quantity'], 'ral_code' => $got['ral_code']], fn ($v) => null !== $v);
        self::assertEqualsCanonicalizing($expected, $actual);
        self::assertEquals($expected, $actual);
    }
}
