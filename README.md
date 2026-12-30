# esphome-mlx90640 + MQTT

ESPHome component for the MLX90640 thermal camera with **MQTT publishing support**.

Forked from [chiahsing/esphome-mlx90640](https://github.com) (originally derived from [Chill-Division/M5Stack-ESPHome](https://github.com)), this version publishes the 32×24 thermal pixel array over MQTT while keeping full ESP-IDF compatibility.

## Features & Changes

* **MQTT Pixel Array Publishing (New):** Publishes the 768 temperature readings as a JSON float array to `<device_name>/thermal/pixels`.
* **ESP-IDF Compatible:** Works without the Arduino framework on any ESPHome-supported board with I2C.
* **Web Server Stream:** Live thermal image remains accessible at `http://your_device.local/thermal-camera`.
* **Flash Friendly:** Avoids writing images to flash storage on every update.
* **Component Adjustments:**
  * Component name: `mlx90640`
  * External `i2c` bus configuration
  * Removed `median_temperature`, `filter_level`, and `refresh_rate`

## Example Configuration

Create a YAML file (e.g., `atom.yaml`) with the following setup *(adjust I2C pins for your board — e.g., `GPIO26`/`GPIO32` for M5Stack Atom Lite)*:

```yaml
esphome:
  name: atom

esp32:
  board: esp32dev
  framework:
    type: esp-idf

wifi:
  ssid: !secret wifi_ssid
  password: !secret wifi_password

mqtt:
  broker: 192.xxx.xxx.xxx
  username: !secret mqtt_user
  password: !secret mqtt_password

external_components:
  - source:
      type: git
      url: https://github.com/comdif/esphome-mlx90640-mqtt
      ref: main
    components: [mlx90640]

i2c:
  sda: GPIO26
  scl: GPIO32
  frequency: 400kHz

mlx90640:
  address: 0x33
  update_interval: 5s
  min_temp: 15.0
  max_temp: 40.0
  min_temperature:
    name: "Min Temp"
  max_temperature:
    name: "Max Temp"
  mean_temperature:
    name: "Mean Temp"
```

## Building & Flashing

1. **First Flash (via USB):** Connect your ESP32 board via USB and run:
   ```bash
   esphome run atom.yaml
   ```
   *(Or click **Install** -> **Plug into this computer** in the ESPHome Dashboard).*

2. **Subsequent Updates (OTA):** Once connected to Wi-Fi, flash updates wirelessly over the air:
   ```bash
   esphome run atom.yaml --device atom.local
   ```

## MQTT Payload Format

* **Topic:** `<device_name>/thermal/pixels` (e.g., `atom/thermal/pixels`)
* **Format:** JSON array of **768 floats** representing the 32×24 thermal grid in degrees Celsius (°C), flattened row by row.

### Example Subscribe Command & Output

```bash
mosquitto_sub -h 192.xxx.xxx.xxx -t "atom/thermal/pixels" -C 1 --retained-only
```

```json
[20.6,21.4,20.4,20.9,21.5,21.8,25.7,27.1,26.2,26.5,25.6,25.5,25.5,24.9,25.2,25.3, ... ,31.7,32.2,32.7,32.3]
```
*(Truncated for readability — the full payload contains all 768 pixel values).*

## Home Assistant Integration (via PHP + Webpage Card / iframe)

Since Home Assistant does not natively render 768-pixel MQTT arrays efficiently on dashboards, this repository includes [`thermal.php`](./thermal.php) to render the thermal image externally and embed it into Home Assistant via a **Webpage (iframe) card**.

### 1. Host `thermal.php`

1. Copy [`thermal.php`](./thermal.php) onto your local web server (e.g., Apache/Nginx with PHP).
2. Configure your MQTT broker IP and topic inside `thermal.php`.

### 2. Add the Lovelace Card in Home Assistant

Add a **Webpage** (`iframe`) card to your Home Assistant dashboard pointing to your hosted file:

```yaml
type: iframe
url: http://<YOUR_WEB_SERVER_IP>/thermal.php
aspect_ratio: 75%
```
### HA Card Example

![Home Assistant Thermal Card](./ha-card-demo.png)

* **Dynamic Auto-Ranging & Smoothing:** Automatically scales the color gradient between the frame's min and max temperatures with bicubic upscaling.
* **Hover Inspection (`°C` + Pixel Index `#0`–`#767`):** Hovering over any point displays its temperature and array index (`[#idx]`), making it easy to identify a specific spot and create a dedicated Home Assistant MQTT sensor for it:

```yaml
mqtt:
  sensor:
    - name: "Thermal Spot"
      state_topic: "atom/thermal/pixels"
      unit_of_measurement: "C"
      value_template: "{{ value_json[399] }}" # Replace 399 with the pixel index shown on hover
```
