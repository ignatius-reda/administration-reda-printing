<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Login Google berhasil</title>
</head>
<body>
    <p>Login Google berhasil. Jika tab utama tidak berpindah, <a href="{{ $destination }}" rel="noreferrer">lanjutkan di jendela ini</a>.</p>
    <script nonce="{{ Vite::cspNonce() }}">
        const channel = new BroadcastChannel(@js($channel));
        channel.onmessage = ({ data }) => {
            if (data === 'close') {
                channel.close();
                window.close();
            }
        };
        channel.postMessage(@js($destination));
    </script>
</body>
</html>
