<?php
namespace App\Core;

/**
 * Client FedaPay (API REST), même principe que la plateforme IPT :
 * - la clé secrète vient de config.local.php (fedapay.cle), jamais du code ;
 * - le statut d'un paiement est toujours relu auprès de FedaPay, jamais déduit
 *   du retour du navigateur.
 */
final class FedaPay
{
    /** Remplaçable en test : fn(string $methode, string $url, ?array $corps): array{status:int, body:string} */
    public static $transport = null;

    private const BASES = [
        'live'    => 'https://api.fedapay.com',
        'sandbox' => 'https://sandbox-api.fedapay.com',
    ];
    private const STATUTS_PAYES = ['approved', 'transferred'];

    public static function disponible(): bool
    {
        return (string) config('fedapay.cle', '') !== '';
    }

    /**
     * @return array{id: string, url: string} identifiant de la transaction et lien de paiement
     */
    public static function creerPaiement(array $o): array
    {
        $telephone = preg_replace('/[^0-9+]/', '', (string) ($o['telephone'] ?? '')) ?? '';
        $client = [
            'firstname' => mb_substr((string) $o['prenom'], 0, 80),
            'lastname'  => mb_substr((string) $o['nom'], 0, 80),
            'email'     => (string) $o['email'],
        ];
        if (strlen($telephone) >= 8 && !empty($o['pays'])) {
            $client['phone_number'] = ['number' => $telephone, 'country' => strtolower((string) $o['pays'])];
        }

        $transaction = self::objet(self::appel('POST', '/transactions', [
            'description' => mb_substr((string) $o['description'], 0, 200),
            'amount'      => (int) $o['montant'],
            'currency'    => ['iso' => 'XOF'],
            'callback_url' => (string) $o['retour'],
            'customer'    => $client,
        ]), ['v1/transaction', 'transaction']);

        $id = (string) ($transaction['id'] ?? '');
        if ($id === '' || !preg_match('/^[0-9]+$/', $id)) {
            throw new \RuntimeException('FedaPay : identifiant de transaction absent');
        }

        $jeton = self::objet(self::appel('POST', '/transactions/' . $id . '/token'), ['v1/token', 'token']);
        $url = (string) ($jeton['url'] ?? '');
        if ($url === '') {
            throw new \RuntimeException('FedaPay : lien de paiement absent');
        }
        return ['id' => $id, 'url' => $url];
    }

    /** @return array{statut: ?string, montant: ?int} */
    public static function statut(string $id): array
    {
        if (!preg_match('/^[0-9]+$/', $id)) {
            return ['statut' => null, 'montant' => null];
        }
        $transaction = self::objet(self::appel('GET', '/transactions/' . $id), ['v1/transaction', 'transaction']);
        return [
            'statut'  => isset($transaction['status']) && is_string($transaction['status']) ? $transaction['status'] : null,
            'montant' => isset($transaction['amount']) && is_numeric($transaction['amount']) ? (int) $transaction['amount'] : null,
        ];
    }

    public static function estPaye(?string $statut): bool
    {
        return $statut !== null && in_array($statut, self::STATUTS_PAYES, true);
    }

    private static function appel(string $methode, string $chemin, ?array $corps = null): array
    {
        $cle = (string) config('fedapay.cle', '');
        if ($cle === '') {
            throw new \RuntimeException('FedaPay non configuré');
        }
        $env = config('paiement.fedapay_env', 'live') === 'sandbox' ? 'sandbox' : 'live';
        $url = self::BASES[$env] . '/v1' . $chemin;

        if (self::$transport !== null) {
            $reponse = (self::$transport)($methode, $url, $corps);
        } else {
            $entetes = ['Authorization: Bearer ' . $cle, 'Accept: application/json'];
            $ch = curl_init($url);
            $options = [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_CUSTOMREQUEST  => $methode,
                CURLOPT_TIMEOUT        => 15,
                CURLOPT_CONNECTTIMEOUT => 8,
            ];
            if ($corps !== null) {
                $entetes[] = 'Content-Type: application/json';
                $options[CURLOPT_POSTFIELDS] = json_encode($corps, JSON_UNESCAPED_UNICODE);
            }
            $options[CURLOPT_HTTPHEADER] = $entetes;
            curl_setopt_array($ch, $options);
            $corpsReponse = curl_exec($ch);
            $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            curl_close($ch);
            $reponse = ['status' => $code, 'body' => is_string($corpsReponse) ? $corpsReponse : ''];
        }

        $json = json_decode((string) $reponse['body'], true);
        if (!is_array($json)) {
            $json = [];
        }
        if ($reponse['status'] < 200 || $reponse['status'] >= 300) {
            throw new \RuntimeException('FedaPay ' . $methode . ' ' . $chemin . ' : HTTP ' . $reponse['status']);
        }
        return $json;
    }

    /** Les réponses peuvent être enveloppées (« v1/transaction ») ou non. */
    private static function objet(array $json, array $cles): array
    {
        foreach ($cles as $cle) {
            if (isset($json[$cle]) && is_array($json[$cle])) {
                return $json[$cle];
            }
        }
        return $json;
    }
}
