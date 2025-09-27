<?php
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

class CriptoApp {

    private $api;
    private $calculadora;
    private $dadosRequisicao;

    public function __construct() {

        $this->api = new CoinGeckoAPI();
        $this->calculadora = new CriptoCalculadora();

        // Pega os dados da requisição (seja POST ou GET)
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $this->dadosRequisicao = json_decode(file_get_contents('php://input'), true);
        } else {
            $this->dadosRequisicao = $_GET;
        }
    }

    // Processa a requisição e retorna os dados

    public function processar() {

        $acao = $this->dadosRequisicao['acao'] ?? 'invalida';

        try {
            switch ($acao) {

                case 'cotacao':
                    return $this->obterCotacao();
                case 'calcular':
                    return $this->calcularCompra();
                default:
                    throw new Exception('Ação inválida.');
            }
        } catch (Exception $e) {
            http_response_code(400); // Bad Request
            return ['erro' => $e->getMessage()];
        }
    }

    // Obtém a cotação de uma moeda

    private function obterCotacao() {

        $moeda = $this->dadosRequisicao['moeda'] ?? null;

        if (!$moeda || !$this->api->isValidMoeda($moeda)) {
            throw new Exception('Moeda inválida.');
        }

        $cotacao = $this->api->getCotacao($moeda);

        if ($cotacao === false) {
            throw new Exception('Erro ao obter cotação da API.');
        }

        return [
            'moeda' => $moeda,
            'nome_moeda' => $this->api->getMoedasSuportadas()[$moeda],
            'cotacao' => $cotacao,
            'cotacao_formatada' => $this->calculadora->formatarReais($cotacao)
        ];
    }

    // Calcula a quantidade de compra

    private function calcularCompra() {
        $moeda = $this->dadosRequisicao['moeda'] ?? null;
        $valor = $this->dadosRequisicao['valor'] ?? null;
        $cotacao = $this->dadosRequisicao['cotacao'] ?? null;

        if (!$moeda || !$valor || !$cotacao) {
            throw new Exception('Dados insuficientes para o cálculo.');
        }

        if (!$this->calculadora->validarValorInvestimento($valor)) {
            throw new Exception('Valor de investimento inválido.');
        }

        $valorFloat = $this->calculadora->converterValorParaFloat($valor);
        $quantidade = $this->calculadora->calcularQuantidadeCompra($valorFloat, $cotacao);

        return [
            'valor_investir' => $valorFloat,
            'valor_investir_formatado' => $this->calculadora->formatarReais($valorFloat),
            'quantidade_compra' => $quantidade,
            'quantidade_compra_formatada' => $this->calculadora->formatarQuantidadeCripto($quantidade),
            'simbolo_moeda' => $this->calculadora->obterSimboloMoeda($moeda)
        ];
    }
}

// Classe para consumir o CoinGecko

class CoinGeckoAPI {

    private $baseUrls = [
        'bitcoin' => 'https://api.coingecko.com/api/v3/simple/price?ids=bitcoin&vs_currencies=brl',
        'ethereum' => 'https://api.coingecko.com/api/v3/simple/price?ids=ethereum&vs_currencies=brl'
    ];

    public function getCotacao($moeda) {
        $url = $this->baseUrls[$moeda];
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_USERAGENT, 'CriptoApp/1.0');
        $response = curl_exec($ch);
        curl_close($ch);

        $data = json_decode($response, true);
        return $data[$moeda]['brl'] ?? false;
    }

    public function getMoedasSuportadas() {
        return ['bitcoin' => 'Bitcoin (BTC)', 'ethereum' => 'Ethereum (ETH)'];
    }

    public function isValidMoeda($moeda) {
        return isset($this->baseUrls[$moeda]);
    }
}

// Classe responsável pelos cálculos

class CriptoCalculadora {

    public function calcularQuantidadeCompra($valorInvestir, $cotacao) {
        return $cotacao > 0 ? $valorInvestir / $cotacao : 0;
    }

    public function formatarReais($valor) {
        return 'R$ ' . number_format($valor, 2, ',', '.');
    }

    public function formatarQuantidadeCripto($quantidade, $decimais = 8) {
        return number_format($quantidade, $decimais, ',', '.');
    }

    public function validarValorInvestimento($valor) {
        return floatval(str_replace(',', '.', $valor)) > 0;
    }

    public function converterValorParaFloat($valor) {
        return floatval(str_replace(',', '.', $valor));
    }

    public function obterSimboloMoeda($moeda) {
        return $moeda === 'bitcoin' ? 'BTC' : 'ETH';
    }
}

// Instancia e executa a aplicação
$app = new CriptoApp();
echo json_encode($app->processar());