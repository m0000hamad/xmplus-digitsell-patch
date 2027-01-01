<?php
// Only called from the authenticated migration endpoint. No private-key export.
final class TransferKeys
{
    private $dir;
    private $key;

    public function __construct(int $uid)
    {
        $base = ROOT . '/config/ssh-vault';
        $master = @file_get_contents($base . '/master');
        if ($uid < 1 || !function_exists('sodium_crypto_secretbox') || strlen((string)$master) !== 32
            || !is_dir($base . '/keys') || is_link($base . '/keys')
            || (fileperms($base . '/keys') & 0077) || (fileperms($base . '/master') & 0037)) {
            fail('SSH storage unavailable');
        }
        $this->key = sodium_crypto_generichash('digitsell-ssh-v1:' . $uid, $master, 32);
        $this->dir = $base . '/keys/' . $uid . '-';
    }

    private function path($id): string
    {
        if (!is_string($id) || !preg_match('/\A[a-f0-9]{32}\z/', $id)) fail('SSH key missing');
        return $this->dir . $id;
    }

    private function read($id): array
    {
        $path = $this->path($id);
        if (is_link($path) || !is_file($path)) fail('SSH key missing');
        $raw = @file_get_contents($path);
        if (strlen((string)$raw) < 41) fail('SSH storage unavailable');
        $plain = sodium_crypto_secretbox_open(substr($raw, 24), substr($raw, 0, 24), $this->key);
        $row = $plain === false ? null : json_decode($plain, true);
        if (($row['id'] ?? '') !== $id) fail('SSH storage unavailable');
        return $row;
    }

    public function all(): array
    {
        $items = [];
        foreach (glob($this->dir . '*') ?: [] as $path) {
            $row = $this->read(substr($path, strlen($this->dir)));
            unset($row['secret']);
            $items[] = $row;
        }
        return $items;
    }

    public function save($label, string $public, string $secret): array
    {
        if (!is_string($label) || trim($label) === '' || strlen($label) > 160
            || preg_match('/[\x00-\x1f\x7f]/', $label)) fail('SSH key name required');
        $label = trim($label);
        foreach ($this->all() as $item) {
            if ($item['public'] === $public) return $item;
            if ($item['label'] === $label) fail('SSH key name taken');
        }
        $id = bin2hex(random_bytes(16));
        $item = compact('id', 'label', 'public');
        $nonce = random_bytes(24);
        $blob = $nonce . sodium_crypto_secretbox(json_encode($item + ['secret' => $secret]), $nonce, $this->key);
        $tmp = dirname($this->dir) . '/.' . $id;
        $handle = @fopen($tmp, 'xb');
        if (!$handle) fail('SSH storage unavailable');
        $ok = chmod($tmp, 0600) && fwrite($handle, $blob) === strlen($blob);
        fclose($handle);
        if (!$ok || !rename($tmp, $this->path($id))) {
            @unlink($tmp);
            fail('SSH storage unavailable');
        }
        return $item;
    }

    public function remove($id): void
    {
        if (!@unlink($this->path($id))) fail('SSH key missing');
    }

    public function useKey(array &$host): void
    {
        $host['secret'] = $this->read($host['keyId'] ?? '')['secret'];
        $host['method'] = 'key';
    }
}
