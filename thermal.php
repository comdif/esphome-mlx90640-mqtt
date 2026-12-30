<?php
// ==================== CONFIGURATION ====================
$mqtt_host  = '127.0.0.1';              // MQTT broker IP or hostname
$mqtt_port  = 1883;                     // MQTT broker port
$mqtt_topic = 'atom/thermal/pixels'; // MQTT topic publishing the 768-pixel JSON array
$refresh_ms = 1500;                     // Browser refresh interval in milliseconds
// =======================================================

if (isset($_GET['data'])) {
    header('Content-Type: application/json');
    header('Cache-Control: no-cache');
    $sock = @fsockopen($mqtt_host, $mqtt_port, $errno, $errstr, 1);
    if (!$sock) { echo '[]'; exit; }
    stream_set_timeout($sock, 2);

    $connect = "\x10\x12\x00\x04MQTT\x04\x02\x00\x05\x00\x06php_th";
    fwrite($sock, $connect);
    fread($sock, 4);

    $topic = $mqtt_topic;
    $subBody = "\x00\x01" . pack('n', strlen($topic)) . $topic . "\x00";
    fwrite($sock, "\x82" . chr(strlen($subBody)) . $subBody);

    $json = '[]';
    $start = microtime(true);
    while (!feof($sock) && (microtime(true) - $start) < 2.5) {
        $hdr = fread($sock, 1);
        if ($hdr === false || $hdr === '') break;
        $type = ord($hdr) & 0xF0;
        $mult = 1; $len = 0;
        do {
            $b = ord(fread($sock, 1));
            $len += ($b & 127) * $mult;
            $mult *= 128;
        } while (($b & 128) !== 0);

        $data = '';
        while (strlen($data) < $len) {
            $chunk = fread($sock, $len - strlen($data));
            if ($chunk === false || $chunk === '') break;
            $data .= $chunk;
        }
        if ($type === 0x30) {
            $tlen = unpack('n', substr($data, 0, 2))[1];
            $json = substr($data, 2 + $tlen);
            break;
        }
    }
    fwrite($sock, "\xe0\x00");
    fclose($sock);
    echo $json;
    exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Thermal</title>
<style>
  html, body {
    margin: 0;
    padding: 0;
    width: 100%;
    height: 100%;
    background: #000;
    overflow: hidden;
    display: flex;
    align-items: center;
    justify-content: center;
    font-family: sans-serif;
  }
  canvas {
    width: min(100vw, 133.33vh);
    height: min(100vh, 75vw);
    display: block;
    cursor: crosshair;
  }
  #tip {
    position: fixed;
    background: rgba(0, 0, 0, 0.85);
    color: #fff;
    padding: 5px 9px;
    border-radius: 4px;
    font-size: 13px;
    font-weight: bold;
    pointer-events: none;
    display: none;
    border: 1px solid #444;
  }
</style>

</head>
<body>
<canvas id="c" width="320" height="240"></canvas>
<div id="tip"></div>

<script>
const canvas = document.getElementById('c');
const ctx = canvas.getContext('2d');
const tip = document.getElementById('tip');
let pixels = [], minT = 20, maxT = 35;

function getColor(t, min, max) {
  let v = Math.max(0, Math.min(1, (t - min) / (max - min || 1)));
  let r = Math.min(255, Math.max(0, 255 * Math.min(4 * v - 1.5, -4 * v + 4.5)));
  let g = Math.min(255, Math.max(0, 255 * Math.min(4 * v - 0.5, -4 * v + 3.5)));
  let b = Math.min(255, Math.max(0, 255 * Math.min(4 * v + 0.5, -4 * v + 2.5)));
  return [r, g, b];
}

function render() {
  if (pixels.length !== 768) return;
  minT = Math.min(...pixels);
  maxT = Math.max(...pixels);

  const off = document.createElement('canvas');
  off.width = 32; off.height = 24;
  const octx = off.getContext('2d');
  const img = octx.createImageData(32, 24);

  for (let y = 0; y < 24; y++) {
    for (let x = 0; x < 32; x++) {
      let [r, g, b] = getColor(pixels[y * 32 + x], minT, maxT);
      let idx = (y * 32 + x) * 4;
      img.data[idx] = r; img.data[idx+1] = g; img.data[idx+2] = b; img.data[idx+3] = 255;
    }
  }
  octx.putImageData(img, 0, 0);
  ctx.imageSmoothingEnabled = true;
  ctx.imageSmoothingQuality = 'high';
  ctx.drawImage(off, 0, 0, 320, 240);
}

canvas.addEventListener('mousemove', e => {
  if (pixels.length !== 768) return;
  const rect = canvas.getBoundingClientRect();
  let x = Math.max(0, Math.min(31, Math.floor(((e.clientX - rect.left) / rect.width) * 32)));
  let y = Math.max(0, Math.min(23, Math.floor(((e.clientY - rect.top) / rect.height) * 24)));
  let idx = y * 32 + x;
  let t = pixels[idx];
  tip.style.display = 'block';
  tip.style.left = (e.clientX + 12) + 'px';
  tip.style.top = (e.clientY + 12) + 'px';
  tip.textContent = `${t.toFixed(1)} °C  [#${idx}]`;
});

canvas.addEventListener('mouseleave', () => tip.style.display = 'none');

async function update() {
  try {
    const res = await fetch('?data=1');
    const data = await res.json();
    if (Array.isArray(data) && data.length === 768) {
      pixels = data;
      render();
    }
  } catch (e) {}
}
setInterval(update, <?php echo (int)$refresh_ms; ?>);
update();
</script>
</body>
</html>
