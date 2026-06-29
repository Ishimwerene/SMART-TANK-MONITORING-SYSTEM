#include <WiFi.h>
#include <HTTPClient.h>
#include <Wire.h>
#include <LiquidCrystal_I2C.h>

const char* WIFI_SSID     = "REDEEMER";
const char* WIFI_PASSWORD = "1234567800";

const char* SERVER_URL = "http://192.168.137.1/TANK_MONITORING_SYSTEM/api/save_reading.php";
const char* CMD_URL    = "http://192.168.137.1/TANK_MONITORING_SYSTEM/api/get_commands.php";

#define TRIG_PIN             13
#define ECHO_PIN             12
#define PUMP_PIN             25
#define RELAY_VALVE_KITCHEN  26
#define RELAY_VALVE_TOILET   27
#define INLET_FLOW_PIN       34
#define OUTLET_FLOW_PIN      35
#define LEAK1_FLOW_PIN       32
#define LEAK2_FLOW_PIN       33

#define PUMP_RELAY_ON   HIGH
#define PUMP_RELAY_OFF  LOW

#define VALVE_RELAY_ON   LOW
#define VALVE_RELAY_OFF  HIGH

const float TANK_HEIGHT_CM = 25.0;
const float LOW_LEVEL      = 30.0;
const float HIGH_LEVEL     = 70.0;

float filteredDistance = -1;
const float FILTER_ALPHA    = 0.20;
const float CHANGE_LIMIT_CM = 0.4;

const float FLOW_CAL   = 7.5;
const float LEAK_LIMIT = 85.0;
const float MIN_FLOW   = 0.2;

const unsigned long FLOW_INTERVAL_MS = 1000;
const unsigned long LCD_INTERVAL_MS  = 2500;
const unsigned long SEND_INTERVAL_MS = 10000;
const unsigned long CMD_INTERVAL_MS  = 3000;

volatile uint32_t inletPulses  = 0;
volatile uint32_t outletPulses = 0;
volatile uint32_t leak1Pulses  = 0;
volatile uint32_t leak2Pulses  = 0;

float waterPercent      = 0.0;
float waterHeightCm     = 0.0;
bool  sensorValid       = false;

float inletFlowLPM      = 0.0;
float outletFlowLPM     = 0.0;
float leak1FlowLPM      = 0.0;
float leak2FlowLPM      = 0.0;

float inletTotalLiters  = 0.0;
float outletTotalLiters = 0.0;

float receivedPercent   = 100.0;
String leakStatus       = "NORMAL";

bool pumpOn           = false;
bool kitchenValveOpen = false;
bool toiletValveOpen  = false;

unsigned long lastFlowTime = 0;
unsigned long lastLCDTime  = 0;
unsigned long lastSendTime = 0;
unsigned long lastCmdTime  = 0;

int lcdPage = 0;

LiquidCrystal_I2C lcd(0x27, 20, 4);

void IRAM_ATTR isrInlet()  { inletPulses++;  }
void IRAM_ATTR isrOutlet() { outletPulses++; }
void IRAM_ATTR isrLeak1()  { leak1Pulses++;  }
void IRAM_ATTR isrLeak2()  { leak2Pulses++;  }

float readDistance();
void calculateWaterLevel();
void calculateFlow(unsigned long now);
void checkLeakage();
void autoPump();
void setPump(bool on);
void setValve(int pin, bool open, bool &state);
void pollCommands();
void sendData();
void connectWiFi();
void updateLCD();
void printSerialData();
void lcdLine(int row, String text);

void setup() {
  Serial.begin(115200);
  Serial.println("\n[BOOT] Water Tank Monitoring System");

  pinMode(PUMP_PIN, OUTPUT);
  digitalWrite(PUMP_PIN, PUMP_RELAY_OFF);

  pinMode(RELAY_VALVE_KITCHEN, OUTPUT);
  digitalWrite(RELAY_VALVE_KITCHEN, VALVE_RELAY_OFF);

  pinMode(RELAY_VALVE_TOILET, OUTPUT);
  digitalWrite(RELAY_VALVE_TOILET, VALVE_RELAY_OFF);

  pinMode(TRIG_PIN, OUTPUT);
  pinMode(ECHO_PIN, INPUT);

  pinMode(INLET_FLOW_PIN, INPUT);
  pinMode(OUTLET_FLOW_PIN, INPUT);
  pinMode(LEAK1_FLOW_PIN, INPUT_PULLUP);
  pinMode(LEAK2_FLOW_PIN, INPUT_PULLUP);

  attachInterrupt(digitalPinToInterrupt(INLET_FLOW_PIN),  isrInlet,  FALLING);
  attachInterrupt(digitalPinToInterrupt(OUTLET_FLOW_PIN), isrOutlet, FALLING);
  attachInterrupt(digitalPinToInterrupt(LEAK1_FLOW_PIN),  isrLeak1,  FALLING);
  attachInterrupt(digitalPinToInterrupt(LEAK2_FLOW_PIN),  isrLeak2,  FALLING);

  Wire.begin(21, 22);
  lcd.begin(20, 4);
  lcd.setBacklight(255);

  lcd.clear();
  lcdLine(0, " Water Tank System  ");
  lcdLine(1, " RP Musanze College ");
  lcdLine(2, " Starting...        ");
  lcdLine(3, " Please wait        ");
  delay(1500);

  connectWiFi();

  lastFlowTime = millis();

  Serial.println("[BOOT] System Ready");
}

void loop() {
  unsigned long now = millis();

  calculateWaterLevel();

  if (sensorValid) {
    autoPump();
  }

  if (now - lastFlowTime >= FLOW_INTERVAL_MS) {
    calculateFlow(now);
    checkLeakage();
    printSerialData();
  }

  if (now - lastCmdTime >= CMD_INTERVAL_MS) {
    if (WiFi.status() == WL_CONNECTED) {
      pollCommands();
    }
    lastCmdTime = now;
  }

  if (now - lastSendTime >= SEND_INTERVAL_MS) {
    if (WiFi.status() != WL_CONNECTED) {
      connectWiFi();
    }

    if (WiFi.status() == WL_CONNECTED) {
      sendData();
    }

    lastSendTime = now;
  }

  if (now - lastLCDTime >= LCD_INTERVAL_MS) {
    updateLCD();
    lastLCDTime = now;
  }

  delay(50);
}

void calculateWaterLevel() {
  float distance = readDistance();

  if (distance >= 0) {
    sensorValid = true;

    if (filteredDistance < 0) {
      filteredDistance = distance;
    } else {
      float diff = abs(distance - filteredDistance);

      if (diff > CHANGE_LIMIT_CM) {
        filteredDistance = (FILTER_ALPHA * distance) + ((1.0 - FILTER_ALPHA) * filteredDistance);
      }
    }

    waterHeightCm = constrain(TANK_HEIGHT_CM - filteredDistance, 0.0, TANK_HEIGHT_CM);
    waterPercent  = round((waterHeightCm / TANK_HEIGHT_CM) * 100.0);

  } else {
    sensorValid = false;
    Serial.println("[WARN] Ultrasonic error - keeping last stable value");
  }
}

float readDistance() {
  const int SAMPLES = 7;
  float readings[SAMPLES];
  int valid = 0;

  for (int i = 0; i < SAMPLES; i++) {
    digitalWrite(TRIG_PIN, LOW);
    delayMicroseconds(2);

    digitalWrite(TRIG_PIN, HIGH);
    delayMicroseconds(10);

    digitalWrite(TRIG_PIN, LOW);

    long duration = pulseIn(ECHO_PIN, HIGH, 60000);

    if (duration > 0) {
      float distance = (duration * 0.0343) / 2.0;

      if (distance >= 2 && distance <= TANK_HEIGHT_CM + 10) {
        readings[valid] = distance;
        valid++;
      }
    }

    delay(25);
  }

  if (valid < 3) {
    return -1;
  }

  for (int i = 0; i < valid - 1; i++) {
    for (int j = i + 1; j < valid; j++) {
      if (readings[j] < readings[i]) {
        float temp = readings[i];
        readings[i] = readings[j];
        readings[j] = temp;
      }
    }
  }

  return readings[valid / 2];
}

void calculateFlow(unsigned long now) {
  float elapsed = (now - lastFlowTime) / 1000.0;

  noInterrupts();

  uint32_t inP  = inletPulses;
  uint32_t outP = outletPulses;
  uint32_t l1   = leak1Pulses;
  uint32_t l2   = leak2Pulses;

  inletPulses  = 0;
  outletPulses = 0;
  leak1Pulses  = 0;
  leak2Pulses  = 0;

  interrupts();

  inletFlowLPM  = (inP  / elapsed) / FLOW_CAL;
  outletFlowLPM = (outP / elapsed) / FLOW_CAL;
  leak1FlowLPM  = (l1   / elapsed) / FLOW_CAL;
  leak2FlowLPM  = (l2   / elapsed) / FLOW_CAL;

  inletTotalLiters  += inletFlowLPM  * (elapsed / 60.0);
  outletTotalLiters += outletFlowLPM * (elapsed / 60.0);

  lastFlowTime = now;
}

void checkLeakage() {
  if (leak1FlowLPM < MIN_FLOW) {
    leakStatus = "NO FLOW";
    receivedPercent = 100.0;
    return;
  }

  receivedPercent = constrain((leak2FlowLPM / leak1FlowLPM) * 100.0, 0.0, 100.0);

  leakStatus = (receivedPercent < LEAK_LIMIT) ? "LEAKAGE" : "NORMAL";
}

void autoPump() {
  if (waterPercent <= LOW_LEVEL) {
    if (!pumpOn) {
      setPump(true);
      Serial.printf("[PUMP-AUTO] ON - level %.1f%%\n", waterPercent);
    }
  }

  else if (waterPercent >= HIGH_LEVEL) {
    if (pumpOn) {
      Serial.printf("[PUMP-AUTO] OFF - level %.1f%%\n", waterPercent);
    }

    setPump(false);
  }
}

void setPump(bool on) {
  pumpOn = on;
  digitalWrite(PUMP_PIN, on ? PUMP_RELAY_ON : PUMP_RELAY_OFF);
}

void setValve(int pin, bool open, bool &state) {
  state = open;
  digitalWrite(pin, open ? VALVE_RELAY_ON : VALVE_RELAY_OFF);
}

void pollCommands() {
  HTTPClient http;

  http.begin(CMD_URL);
  http.setTimeout(4000);

  int code = http.GET();

  if (code != HTTP_CODE_OK) {
    Serial.printf("[CMD] Failed: %d\n", code);
    http.end();
    return;
  }

  String body = http.getString();
  http.end();

  // Pump command removed.
  // Pump is now controlled ONLY by tank water level using autoPump().

  bool cmdKitchen = body.indexOf("\"valve_kitchen\":\"OPEN\"") >= 0;

  if (cmdKitchen != kitchenValveOpen) {
    setValve(RELAY_VALVE_KITCHEN, cmdKitchen, kitchenValveOpen);
    Serial.printf("[CMD] Kitchen -> %s\n", cmdKitchen ? "OPEN" : "CLOSED");
  }

  bool cmdToilet = body.indexOf("\"valve_toilet\":\"OPEN\"") >= 0;

  if (cmdToilet != toiletValveOpen) {
    setValve(RELAY_VALVE_TOILET, cmdToilet, toiletValveOpen);
    Serial.printf("[CMD] Toilet -> %s\n", cmdToilet ? "OPEN" : "CLOSED");
  }
}

void sendData() {
  HTTPClient http;

  http.begin(SERVER_URL);
  http.addHeader("Content-Type", "application/x-www-form-urlencoded");
  http.setTimeout(8000);

  String payload =
    "water_level_cm="       + String(waterHeightCm, 2) +
    "&water_level_percent=" + String(waterPercent, 2) +
    "&inlet_flow_lpm="      + String(inletFlowLPM, 2) +
    "&outlet_flow_lpm="     + String(outletFlowLPM, 2) +
    "&sensor_1_flow_lpm="   + String(leak1FlowLPM, 2) +
    "&sensor_2_flow_lpm="   + String(leak2FlowLPM, 2) +
    "&received_percent="    + String(receivedPercent, 2) +
    "&leak_status="         + leakStatus +
    "&pump_status="         + String(pumpOn ? "ON" : "OFF") +
    "&kitchen_valve="       + String(kitchenValveOpen ? "OPEN" : "CLOSED") +
    "&toilet_valve="        + String(toiletValveOpen ? "OPEN" : "CLOSED");

  int code = http.POST(payload);

  if (code == HTTP_CODE_OK) {
    Serial.println("[HTTP] Sent OK: " + http.getString());
  } else {
    Serial.printf("[HTTP] Error: %d\n", code);
  }

  http.end();
}

void printSerialData() {
  Serial.println("────────────────────────────────────");

  if (sensorValid) {
    Serial.printf("TANK LEVEL : %.1f cm | %.1f%%\n", waterHeightCm, waterPercent);
  } else {
    Serial.println("TANK LEVEL : SENSOR ERROR");
  }

  Serial.printf("PUMP       : %s\n", pumpOn ? "ON" : "OFF");
  Serial.printf("PUMP GPIO  : %s\n", pumpOn ? "HIGH" : "LOW");

  Serial.printf("KITCHEN    : %s\n", kitchenValveOpen ? "OPEN" : "CLOSED");
  Serial.printf("TOILET     : %s\n", toiletValveOpen ? "OPEN" : "CLOSED");

  Serial.println("────────────────────────────────────");

  Serial.printf("INLET      : %.2f L/min\n", inletFlowLPM);
  Serial.printf("OUTLET     : %.2f L/min\n", outletFlowLPM);

  Serial.println("────────────────────────────────────");

  Serial.printf("LEAK S1    : %.2f L/min\n", leak1FlowLPM);
  Serial.printf("LEAK S2    : %.2f L/min\n", leak2FlowLPM);
  Serial.printf("RECEIVED   : %.1f%%\n", receivedPercent);
  Serial.printf("LEAK STATUS: %s\n", leakStatus.c_str());

  Serial.println("────────────────────────────────────\n");
}

void updateLCD() {
  lcd.clear();

  switch (lcdPage) {
    case 0:
      lcdLine(0, " WATER TANK         ");

      if (sensorValid) {
        lcdLine(1, " Level:" + String(waterPercent, 0) + "%          ");
        lcdLine(2, " Height:" + String(waterHeightCm, 1) + "cm      ");
      } else {
        lcdLine(1, " Level: SENSOR ERR  ");
        lcdLine(2, " Check ultrasonic   ");
      }

      lcdLine(3, " Pump:" + String(pumpOn ? "ON " : "OFF") +
                 " WiFi:" + String(WiFi.status() == WL_CONNECTED ? "OK" : "NO"));
      break;

    case 1:
      lcdLine(0, " FLOW RECORD        ");
      lcdLine(1, " In :" + String(inletFlowLPM, 2) + " L/min   ");
      lcdLine(2, " Out:" + String(outletFlowLPM, 2) + " L/min   ");
      lcdLine(3, " Inlet/Outlet       ");
      break;

    case 2:
      lcdLine(0, " LEAKAGE SENSORS    ");
      lcdLine(1, " S1:" + String(leak1FlowLPM, 2) + " L/min   ");
      lcdLine(2, " S2:" + String(leak2FlowLPM, 2) + " L/min   ");
      lcdLine(3, " Recv:" + String(receivedPercent, 0) + "%       ");
      break;

    case 3:
      lcdLine(0, " SYSTEM STATUS      ");
      lcdLine(1, " Leak:" + leakStatus + "       ");
      lcdLine(2, " Kitchen:" + String(kitchenValveOpen ? "OPEN" : "CLOSED"));
      lcdLine(3, " Toilet :" + String(toiletValveOpen ? "OPEN" : "CLOSED"));
      break;
  }

  lcdPage = (lcdPage + 1) % 4;
}

void lcdLine(int row, String text) {
  while ((int)text.length() < 20) {
    text += " ";
  }

  lcd.setCursor(0, row);
  lcd.print(text.substring(0, 20));
}

void connectWiFi() {
  Serial.print("[WiFi] Connecting to ");
  Serial.println(WIFI_SSID);

  WiFi.begin(WIFI_SSID, WIFI_PASSWORD);

  lcd.clear();
  lcdLine(0, " Connecting WiFi... ");
  lcdLine(1, " " + String(WIFI_SSID));
  lcdLine(2, " Please wait        ");

  int tries = 0;

  while (WiFi.status() != WL_CONNECTED && tries < 30) {
    delay(500);
    Serial.print(".");
    tries++;
  }

  if (WiFi.status() == WL_CONNECTED) {
    String ip = WiFi.localIP().toString();

    Serial.println("\n[WiFi] Connected");
    Serial.println(ip);

    lcd.clear();
    lcdLine(0, " WiFi Connected     ");
    lcdLine(1, " IP:");
    lcdLine(2, " " + ip);
    lcdLine(3, " System Online      ");
  } else {
    Serial.println("\n[WiFi] Failed");

    lcd.clear();
    lcdLine(0, " WiFi Failed        ");
    lcdLine(1, " Running Offline    ");
  }

  delay(2000);
}