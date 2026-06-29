# ESP32 — Water Tank IMS Firmware
## RP Musanze College — IoT-Based Water Tank Monitoring System

---

## Required Libraries
Install via **Arduino IDE → Tools → Manage Libraries**

| Library | Author | Version |
|---|---|---|
| `LiquidCrystal_I2C` | Frank de Brabander | Latest |
| `WiFi` | Built-in (ESP32 board package) | — |
| `HTTPClient` | Built-in (ESP32 board package) | — |

---

## Board Setup (Arduino IDE)

| Setting | Value |
|---|---|
| Board | ESP32 Dev Module |
| Upload Speed | 115200 |
| Flash Size | 4MB (32Mb) |
| Partition Scheme | Default 4MB with spiffs |
| CPU Frequency | 240MHz |
| Port | COM port of your ESP32 |

---

## Pin Mapping

### HC-SR04 Ultrasonic Sensor (Water Level)
| Sensor Pin | ESP32 GPIO | Wire Color (suggested) |
|---|---|---|
| VCC | 5V | Red |
| GND | GND | Black |
| TRIG | GPIO 13 | Yellow |
| ECHO | GPIO 12 | Green |

> Measures distance from sensor to water surface.
> Tank height = 50 cm. Sensor offset from top = 3 cm.

---

### Flow Sensors — YF-S201 (Water Flow)
| Sensor | ESP32 GPIO | Notes |
|---|---|---|
| Inlet flow | GPIO 34 | Input-only pin — add 10kΩ pull-up resistor to 3.3V |
| Outlet flow | GPIO 35 | Input-only pin — add 10kΩ pull-up resistor to 3.3V |
| Leak Sensor 1 | GPIO 32 | Internal pull-up enabled in code |
| Leak Sensor 2 | GPIO 33 | Internal pull-up enabled in code |

> All flow sensors: VCC → 5V, GND → GND, Signal → GPIO above.
> Calibration: 7.5 pulses per litre/min (YF-S201 default).

---

### Relay Module (LOW = relay ON / device activates)
| Relay | Controls | ESP32 GPIO | Notes |
|---|---|---|---|
| RELAY 1 | Kitchen Valve | GPIO 26 | LOW = valve opens |
| RELAY 2 | Toilet Valve | GPIO 27 | LOW = valve opens |
| RELAY 3 | Water Pump | GPIO 25 | LOW = pump ON |

> All relays: VCC → 5V, GND → GND, IN → GPIO above.
> At startup all relays are set HIGH (OFF) for safety.

---

### 20×4 I2C LCD Display
| LCD Pin | ESP32 GPIO | Notes |
|---|---|---|
| VCC | 5V | — |
| GND | GND | — |
| SDA | GPIO 21 | I2C data |
| SCL | GPIO 22 | I2C clock |

> Default I2C address: `0x27`. If LCD does not display, try `0x3F`.
> Change in code: `LiquidCrystal_I2C lcd(0x27, 20, 4);`

---

### WiFi
| Setting | Value |
|---|---|
| Module | Built-in ESP32 WiFi (2.4 GHz) |
| Protocol | HTTP (same LAN as server) |
| No extra wiring needed | — |

---

## Full Wiring Summary

```
ESP32 GPIO  →  Component
─────────────────────────────────────────
GPIO 12     →  HC-SR04 ECHO
GPIO 13     →  HC-SR04 TRIG
GPIO 21     →  LCD SDA
GPIO 22     →  LCD SCL
GPIO 25     →  Relay PUMP (IN3)
GPIO 26     →  Relay KITCHEN VALVE (IN1)
GPIO 27     →  Relay TOILET VALVE (IN2)
GPIO 32     →  Flow Sensor LEAK 1 (Signal)
GPIO 33     →  Flow Sensor LEAK 2 (Signal)
GPIO 34     →  Flow Sensor INLET (Signal) + 10kΩ pull-up to 3.3V
GPIO 35     →  Flow Sensor OUTLET (Signal) + 10kΩ pull-up to 3.3V
3.3V        →  Pull-up resistors (GPIO 34 & 35)
5V          →  HC-SR04 VCC, LCD VCC, Relay VCC, Flow Sensors VCC
GND         →  All component GND pins
```

---

## Tank Configuration (edit in .ino if needed)

```cpp
const float TANK_HEIGHT_CM       = 50.0;  // Physical tank height in cm
const float SENSOR_OFFSET_CM     = 3.0;   // Distance from sensor face to max water level
const float LOW_LEVEL_THRESHOLD  = 25.0;  // % — auto pump turns ON below this
const float FULL_LEVEL_THRESHOLD = 90.0;  // % — auto pump turns OFF above this
const float LEAK_DIFF_THRESHOLD  = 2.0;   // L/min — leakage suspected above this
const float FLOW_CAL             = 7.5;   // YF-S201 pulses per L/min
```

---

## WiFi & Server Configuration (edit before uploading)

```cpp
const char* WIFI_SSID     = "YOUR_WIFI_NAME";
const char* WIFI_PASSWORD = "YOUR_WIFI_PASSWORD";
const char* SERVER_URL    = "http://YOUR_SERVER_IP/TANK_MONITORING_SYSTEM/api/save_reading.php";
const char* CMD_URL       = "http://YOUR_SERVER_IP/TANK_MONITORING_SYSTEM/api/get_commands.php";
```

> Replace `YOUR_SERVER_IP` with the IP address of the PC running XAMPP.
> Find it by running `ipconfig` (Windows) or `ifconfig` (Linux/Mac) on the server PC.
> Example: `http://192.168.1.100/TANK_MONITORING_SYSTEM/api/save_reading.php`

---

## API Endpoints Used by ESP32

| Endpoint | Method | Interval | Description |
|---|---|---|---|
| `api/save_reading.php` | POST | Every 15s | Sends all sensor data to database |
| `api/get_commands.php` | GET | Every 3s | Polls pump & valve commands from dashboard |
| `api/control_pump.php` | POST | On demand | Direct pump state override |
| `api/control_valve.php` | POST | On demand | Direct valve state override |

### POST payload sent to `save_reading.php`
```
water_level_cm=24.50
water_level_percent=49.00
inlet_flow_lpm=12.30
outlet_flow_lpm=10.20
sensor_1_flow_lpm=4.80
sensor_2_flow_lpm=4.90
pump_status=OFF
```

### GET response from `get_commands.php`
```json
{
  "pump": "OFF",
  "valve_kitchen": "OPEN",
  "valve_toilet": "CLOSED"
}
```

---

## LCD Display Pages (cycles every 2.5s)

| Page | Content |
|---|---|
| Page 1 | Water level %, height cm, WiFi status, pump state |
| Page 2 | Inlet flow, outlet flow, flow difference |
| Page 3 | Leak sensor 1, leak sensor 2, leakage status |
| Page 4 | Kitchen valve state, toilet valve state |

---

## Auto Pump Logic

```
Water level ≤ 25%  →  Pump turns ON  automatically
Water level ≥ 90%  →  Pump turns OFF automatically
Dashboard command  →  Overrides auto logic immediately
```

---

## Leakage Detection Logic

```
Outlet flow − (Leak Sensor 1 + Leak Sensor 2) > 2.0 L/min
→ Leakage SUSPECTED — alert logged to database
→ Maintenance dashboard shows red alert banner
```
