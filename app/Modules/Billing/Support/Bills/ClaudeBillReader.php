<?php

declare(strict_types=1);

namespace App\Modules\Billing\Support\Bills;

use Anthropic\Beta\Messages\BetaBase64ImageSource;
use Anthropic\Beta\Messages\BetaBase64ImageSource\MediaType;
use Anthropic\Beta\Messages\BetaBase64PDFSource;
use Anthropic\Beta\Messages\BetaImageBlockParam;
use Anthropic\Beta\Messages\BetaRequestDocumentBlock;
use Anthropic\Beta\Messages\BetaTextBlock;
use Anthropic\Beta\Messages\BetaTextBlockParam;
use Anthropic\Beta\Messages\BetaUserMessageParam;
use Anthropic\Client;
use Anthropic\Core\Exceptions\BadRequestException;
use Anthropic\Core\Exceptions\ContentTooLargeException;
use Anthropic\Core\Exceptions\UnprocessableEntityException;
use GuzzleHttp\Client as GuzzleClient;
use Psr\Http\Client\ClientInterface;

/**
 * SP6, capa 2: Claude lee la factura y responde JSON con el esquema estricto del §4 del PRD
 * (salida estructurada). El texto de un PDF se manda como texto; una foto o un escaneo, como
 * imagen o documento.
 *
 * - Modelo y clave en `services.anthropic` (UTILITY_EXTRACTOR_MODEL, ANTHROPIC_API_KEY).
 * - Si el modelo se niega, pasa al de respaldo en la misma llamada (`fallbacks`).
 * - Un pedido que la API rechaza o una respuesta sin el esquema es UnreadableBill (se carga a
 *   mano); un corte de red o un 5xx se lanza tal cual, para que la cola reintente.
 */
final class ClaudeBillReader implements BillReader
{
    private const string SYSTEM = <<<'TXT'
        You read Bolivian utility bills and payment notices (electricity, water, gas) and return their data as JSON.
        Use only what is printed on the document; when a field is missing or unreadable, return null for it, never a guess.
        - provider: the company that issued it, one of the given names.
        - account_number: the customer, supply or meter number (Nro. de Consumidor, NUS, Código Fijo, Nro. de Cuenta, Código de Asociado).
        - billing_period: the month consumed, as YYYY-MM.
        - previous_reading, current_reading, consumption: the meter readings and the consumption, as plain numbers.
        - unit: kWh for electricity, m3 for water and gas.
        - total_amount_bs: the total to pay in bolivianos, as a plain number.
        - due_date: the due date, as YYYY-MM-DD.
        TXT;

    public function __construct(
        #[\SensitiveParameter]
        private readonly ?string $apiKey,
        private readonly string $model,
        private readonly ?ClientInterface $transporter = null,
    ) {}

    public function available(): bool
    {
        return $this->apiKey !== null && $this->apiKey !== '';
    }

    public function read(string $absolutePath, string $mime, string $text, array $providers, ?string $detected): array
    {
        if (! $this->available()) {
            throw new UnreadableBill('Sin clave de la IA.');
        }

        $hint = 'Possible providers: '.implode(', ', $providers).'.'.($detected === null ? '' : " The text mentions {$detected}.");

        try {
            $message = $this->client()->beta->messages->create(
                maxTokens: 16000,
                messages: [BetaUserMessageParam::with([$this->document($absolutePath, $mime, $text), BetaTextBlockParam::with($hint)])],
                model: $this->model,
                fallbacks: 'default',
                outputConfig: ['effort' => 'medium', 'format' => ['type' => 'json_schema', 'schema' => self::schema($providers)]],
                system: self::SYSTEM,
                betas: ['server-side-fallback-2026-07-01'],
            );
        } catch (BadRequestException|ContentTooLargeException|UnprocessableEntityException $exception) {
            throw new UnreadableBill('La IA no aceptó el archivo.', previous: $exception);
        }

        if ($message->stopReason !== 'end_turn') {
            throw new UnreadableBill("La IA no la leyó ({$message->stopReason}).");
        }

        foreach (array_reverse($message->content) as $block) {
            if ($block instanceof BetaTextBlock) {
                $data = json_decode($block->text, true);

                if (is_array($data)) {
                    /** @var array<string, mixed> $data */
                    return $data;
                }
            }
        }

        throw new UnreadableBill('La IA no devolvió datos.');
    }

    private function client(): Client
    {
        return new Client(apiKey: $this->apiKey, requestOptions: [
            'transporter' => $this->transporter ?? new GuzzleClient(['timeout' => 120.0]),
            'maxRetries' => 2,
        ]);
    }

    private function document(string $absolutePath, string $mime, string $text): BetaTextBlockParam|BetaImageBlockParam|BetaRequestDocumentBlock
    {
        if ($text !== '') {
            return BetaTextBlockParam::with("<bill>\n{$text}\n</bill>");
        }

        $data = base64_encode((string) file_get_contents($absolutePath));

        if ($mime === 'application/pdf') {
            return BetaRequestDocumentBlock::with(BetaBase64PDFSource::with($data));
        }

        $type = MediaType::tryFrom($mime) ?? throw new UnreadableBill("Formato no admitido: {$mime}.");

        return BetaImageBlockParam::with(BetaBase64ImageSource::with($data, $type));
    }

    /**
     * El esquema del §4 del PRD (sin la ciudad, que sale de la empresa). Todo es obligatorio y
     * puede ser null: así la IA no inventa lo que no está.
     *
     * @param  list<string>  $providers
     * @return array<string, mixed>
     */
    public static function schema(array $providers): array
    {
        $nullable = fn (array $type): array => ['anyOf' => [$type, ['type' => 'null']]];
        $properties = [
            'provider' => $nullable(['type' => 'string', 'enum' => $providers]),
            'service_type' => $nullable(['type' => 'string', 'enum' => ['electricity', 'water', 'gas']]),
            'account_number' => $nullable(['type' => 'string']),
            'billing_period' => $nullable(['type' => 'string']),
            'previous_reading' => $nullable(['type' => 'number']),
            'current_reading' => $nullable(['type' => 'number']),
            'consumption' => $nullable(['type' => 'number']),
            'unit' => $nullable(['type' => 'string', 'enum' => ['kWh', 'm3']]),
            'total_amount_bs' => $nullable(['type' => 'number']),
            'due_date' => $nullable(['type' => 'string']),
        ];

        return [
            'type' => 'object',
            'properties' => $properties,
            'required' => array_keys($properties),
            'additionalProperties' => false,
        ];
    }
}
