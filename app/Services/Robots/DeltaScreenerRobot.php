<?php

namespace App\Services\Robots;

use App\Services\Robots\Contracts\RobotContract;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Screening estatístico de setup de entrada por limiar fixo (origem: DeltaStats).
 *
 * Regra (por dia): preço-alvo = fechamento do pregão anterior * (1 - limiar) na compra, ou
 * * (1 + limiar) na venda. O trade dispara se a mínima/máxima do dia tocar o alvo (se o ativo
 * abrir além do alvo, entra na abertura); a saída é sempre o fechamento. Ferramenta de triagem: sem custos, slippage ou liquidez, e cada
 * dia é independente.
 */
class DeltaScreenerRobot implements RobotContract
{
    /** Volume financeiro nativo da fonte (cripto) ou, sem ele, estimado por volume * fechamento. */
    private const FINANCIAL_VOLUME = 'COALESCE(c.quote_volume, c.volume * c.close)';

    public function rules(): array
    {
        return [
            'market' => ['required', 'in:b3,us,crypto'],
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after_or_equal:start_date'],
            'threshold' => ['required', 'numeric', 'gt:0', 'max:50'],
            'side' => ['required', 'in:buy,sell'],
            'symbols' => ['sometimes', 'array', 'max:100'],
            'symbols.*' => ['string', 'max:30'],
        ];
    }

    /** A lista de ativos agrupa todos os candles; muda no máximo a cada coleta, então vale cachear. */
    public const OPTIONS_CACHE_KEY = 'robots.delta-screener.options';

    public function options(): array
    {
        return Cache::remember(self::OPTIONS_CACHE_KEY, 300, fn () => $this->buildOptions());
    }

    private function buildOptions(): array
    {
        $markets = [];

        foreach (config('market.markets') as $code => $market) {
            $markets[$code] = ['label' => $market['label'], 'symbols' => [], 'from' => null, 'to' => null];
        }

        $assets = DB::table('market_assets as a')
            ->leftJoin('market_candles as c', 'c.market_asset_id', '=', 'a.id')
            ->groupBy('a.id', 'a.market', 'a.symbol', 'a.name')
            ->orderBy('a.symbol')
            ->selectRaw('a.market, a.symbol, a.name, MIN(c.date) as from_date, MAX(c.date) as to_date, COUNT(c.id) as candles')
            ->get();

        foreach ($assets as $asset) {
            if (! $asset->candles || ! isset($markets[$asset->market])) {
                continue;
            }

            $market = &$markets[$asset->market];
            $market['symbols'][] = ['symbol' => $asset->symbol, 'name' => $asset->name];
            $market['from'] = min($market['from'] ?? $asset->from_date, $asset->from_date);
            $market['to'] = max($market['to'] ?? $asset->to_date, $asset->to_date);
            unset($market);
        }

        return ['markets' => $markets];
    }

    public function run(array $params): array
    {
        [$entry, $triggered, $result] = $this->expressions($params);

        $rows = $this->triggeredCandles($params, $triggered)
            ->selectRaw('a.symbol, a.name, COUNT(*) as total_trades')
            ->selectRaw("SUM(CASE WHEN ({$result}) > 0 THEN 1 ELSE 0 END) as gains")
            ->selectRaw("SUM(CASE WHEN ({$result}) <= 0 THEN 1 ELSE 0 END) as losses")
            ->selectRaw("ROUND(SUM({$result}), 4) as net_result")
            ->selectRaw("ROUND(AVG({$result}), 4) as avg_result")
            ->selectRaw("ROUND(MAX({$result}), 4) as best_trade")
            ->selectRaw("ROUND(MIN({$result}), 4) as worst_trade")
            ->selectRaw('ROUND(AVG(c.volume), 0) as avg_volume')
            ->selectRaw('ROUND(AVG('.self::FINANCIAL_VOLUME.'), 2) as avg_financial_volume')
            ->selectRaw("ROUND(SUM(CASE WHEN ({$result}) > 0 THEN 1 ELSE 0 END) / COUNT(*) * 100, 2) as win_rate")
            ->groupBy('a.id', 'a.symbol', 'a.name')
            ->orderByDesc('net_result')
            ->limit(500)
            ->get();

        return [
            'rows' => $rows,
            'summary' => [
                'assets' => $rows->count(),
                'total_trades' => (int) $rows->sum('total_trades'),
                'gains' => (int) $rows->sum('gains'),
                'losses' => (int) $rows->sum('losses'),
                'net_result' => round((float) $rows->sum('net_result'), 4),
            ],
        ];
    }

    public function detail(array $params, string $symbol): array
    {
        [$entry, $triggered, $result] = $this->expressions($params);

        $trades = $this->triggeredCandles($params, $triggered)
            ->where('a.symbol', $symbol)
            ->selectRaw('c.date, c.open, c.low, c.high, c.close, c.volume')
            ->selectRaw('ROUND('.self::FINANCIAL_VOLUME.', 2) as financial_volume')
            ->selectRaw('pv.prev_close as prev_close')
            ->selectRaw("ROUND({$entry}, 6) as entry_price")
            ->selectRaw("ROUND({$result}, 4) as result")
            ->orderBy('c.date')
            ->get();

        return ['symbol' => $symbol, 'trades' => $trades];
    }

    /**
     * Regras de "ativos operáveis": o ativo só passa se cumprir todas as regras ligadas.
     * Padrão usado pelos alunos: mais de 10 operações, acerto acima de 70%, média acima
     * de 0,20% por operação e pior perda menor que 4%.
     */
    public const ASSET_RULE_KEYS = ['min_trades', 'min_win_rate', 'min_avg_result', 'max_worst_loss'];

    public function defaultSettings(): array
    {
        return [
            'asset_rules' => [
                'min_trades' => ['enabled' => true, 'value' => 10],
                'min_win_rate' => ['enabled' => true, 'value' => 70],
                'min_avg_result' => ['enabled' => true, 'value' => 0.2],
                'max_worst_loss' => ['enabled' => true, 'value' => 4],
            ],
        ];
    }

    public function settingsRules(): array
    {
        $rules = ['asset_rules' => ['required', 'array:'.implode(',', self::ASSET_RULE_KEYS)]];
        $limits = [
            'min_trades' => ['integer', 'min:0', 'max:100000'],
            'min_win_rate' => ['numeric', 'min:0', 'max:100'],
            'min_avg_result' => ['numeric', 'min:-100', 'max:100'],
            'max_worst_loss' => ['numeric', 'min:0', 'max:100'],
        ];

        foreach ($limits as $key => $valueRules) {
            $rules["asset_rules.{$key}"] = ['required', 'array:enabled,value'];
            $rules["asset_rules.{$key}.enabled"] = ['required', 'boolean'];
            // Regra desligada pode vir com o campo vazio: o valor só é obrigatório se ela estiver ligada.
            $rules["asset_rules.{$key}.value"] = ["required_if_accepted:asset_rules.{$key}.enabled", 'nullable', ...$valueRules];
        }

        return $rules;
    }

    /**
     * Candles that touched the entry price, within market/period (and optional symbols).
     *
     * O fechamento anterior vem de LAG() num derived table (calculado uma vez por candle, com
     * histórico anterior ao início do período). Ficam de fora os dias sem pregão anterior, os
     * que vêm depois de um buraco conhecido nos dados e os com lacuna acima de `max_gap_days`.
     */
    private function triggeredCandles(array $params, string $triggered): Builder
    {
        $market = $params['market'];

        $prev = DB::table('market_candles as k')
            ->join('market_assets as m', 'm.id', '=', 'k.market_asset_id')
            ->where('m.market', $market)
            ->select('k.id')
            ->selectRaw('LAG(k.close) OVER (PARTITION BY k.market_asset_id ORDER BY k.date) as prev_close')
            ->selectRaw('LAG(k.date) OVER (PARTITION BY k.market_asset_id ORDER BY k.date) as prev_date');

        $query = DB::table('market_candles as c')
            ->join('market_assets as a', 'a.id', '=', 'c.market_asset_id')
            ->joinSub($prev, 'pv', 'pv.id', '=', 'c.id')
            ->where('a.market', $market)
            ->whereBetween('c.date', [$params['start_date'], $params['end_date']])
            ->whereNotNull('pv.prev_close')
            ->whereRaw($triggered);

        $maxGap = (int) config("market.markets.{$market}.max_gap_days", 5);
        $query->whereRaw('pv.prev_date >= '.$this->minusDays($maxGap));

        foreach (config("market.markets.{$market}.known_gaps", []) as $gapDate) {
            $query->whereRaw('NOT (c.date > ? AND pv.prev_date < ?)', [$gapDate, $gapDate]);
        }

        if (! empty($params['symbols'])) {
            $query->whereIn('a.symbol', $params['symbols']);
        }

        return $query;
    }

    private function minusDays(int $days): string
    {
        return DB::getDriverName() === 'sqlite'
            ? "date(c.date, '-{$days} days')"
            : "DATE_SUB(c.date, INTERVAL {$days} DAY)";
    }

    /**
     * Entrada = fechamento anterior -/+ limiar (preço-alvo). Se o ativo já abre além do alvo
     * (gap), a ordem executa na abertura, que é o preço real.
     *
     * @return array{0: string, 1: string, 2: string} entry price, trigger condition and % result SQL
     */
    private function expressions(array $params): array
    {
        $isBuy = $params['side'] === 'buy';
        // Limiar já validado como numérico; vira literal para não depender da ordem de bindings.
        $threshold = sprintf('%.10F', (float) $params['threshold'] / 100);

        $target = $isBuy ? "(pv.prev_close * (1 - {$threshold}))" : "(pv.prev_close * (1 + {$threshold}))";
        $entry = $isBuy
            ? "(CASE WHEN c.open < {$target} THEN c.open ELSE {$target} END)"
            : "(CASE WHEN c.open > {$target} THEN c.open ELSE {$target} END)";

        return [
            $entry,
            $isBuy ? "c.low <= {$target}" : "c.high >= {$target}",
            $isBuy
                ? "(c.close - {$entry}) * 100.0 / {$entry}"
                : "({$entry} - c.close) * 100.0 / {$entry}",
        ];
    }
}
