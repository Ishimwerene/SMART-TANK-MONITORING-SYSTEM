#include <Wire.h>
#include <LiquidCrystal_I2C.h>
#include <WiFi.h>
#include <HTTPClient.h>

// =====================
// LCD
// =====================
LiquidCrystal_I2C lcd(0x27, 20, 4);

// =====================
// TANK ULTRASONIC
// =====================
#define TRIG_PIN 13
#define ECHO_PIN 12

// =====================
// LINE ULTRASONICS
// =====================
#define HOSTEL_TRIG_PIN 18
#define HOSTEL_ECHO_PIN 19

#define TOILET_TRIG_PIN 4
#define TOILET_ECHO_PIN 5

// =====================
// RELAYS
// =====================
#define HOSTEL_RELAY 26
#define TOILET_RELAY  27
#define PUMP_PIN      25

// =====================
// RELAY LOGIC
// =====================
#define RELAY_ON  LOW
#define RELAY_OFF HIGH

#define PUMP_ON  HIGH
#define PUMP_OFF LOW

// =====================
// FLOW SENSORS
// =====================
#define INLET_FLOW_PIN 34
#define OUTLET_FLOW_PIN 35

volatile int inletPulses = 0;
volatile int outletPulses = 0;

volatile unsigned long lastInletPulseTime = 0;
volatile unsigned long lastOutletPulseTime = 0;

float inletFlowLPM = 0;
float outletFlowLPM = 0;

unsigned long lastFlowTime = 0;

// =====================
// LEAKAGE SENSORS
// =====================
#define LEAK_INLET_PIN  32
#define LEAK_OUTLET_PIN 33

volatile int leakInPulses = 0;
volatile int leakOutPulses = 0;

float leakEfficiency = 100;
String leakStatus = "NORMAL";

const float LEAK_THRESHOLD = 80.0;

// leak detection timing
bool leakRawDetected = false;
unsigned long leakStartTime = 0;
const unsigned long LEAK_CONFIRM_TIME = 5000;

// =====================
// SETTINGS
// =====================
float limitDistance = 15.0;

const float TANK_HEIGHT_CM = 25.0;
const float LOW_LEVEL = 30.0;
const float HIGH_LEVEL = 70.0;

const float MIN_FLOW = 0.3;

const char* WIFI_SSID = "tank_monitoring";
const char* WIFI_PASSWORD = "1234567800";
const char* SERVER_URL = "http://192.168.137.1/TANK_MONITORING_SYSTEM/api/save_reading.php";

unsigned long lastSendTime = 0;
const unsigned long SEND_INTERVAL = 15000;

float sensor1FlowLPM = 0;
float sensor2FlowLPM = 0;
unsigned long lastLeakTime = 0;

bool pumpState = false;

// Track valve states in variables (same pattern as pumpState)
// so we don't rely on digitalRead() on output pins
bool hostelValveOpen = false;
bool toiletValveOpen = false;

// =====================
// LCD PAGE SYSTEM
// =====================
unsigned long lastLCDChange = 0;
int lcdPage = 0;

// =====================
// INTERRUPTS
// =====================
void IRAM_ATTR inletISR() {
  unsigned long t = millis();

  if (t - lastInletPulseTime > 5) {
    inletPulses++;
    lastInletPulseTime = t;
  }
}

void IRAM_ATTR outletISR() {
  unsigned long t = millis();

  if (t - lastOutletPulseTime > 5) {
    outletPulses++;
    lastOutletPulseTime = t;
  }
}

void IRAM_ATTR leakInISR() {
  leakInPulses++;
}

void IRAM_ATTR leakOutISR() {
  leakOutPulses++;
}

// =====================
// SETUP
// =====================
void setup() {

  Serial.begin(115200);

  // LCD
  Wire.begin(21, 22);
  lcd.begin(20, 4);
  lcd.backlight();

  lcd.clear();
  lcd.setCursor(0, 0);
  lcd.print("SMART WATER SYS");
  lcd.setCursor(0, 1);
  lcd.print("Starting...");
  delay(2000);

  // ultrasonic
  pinMode(TRIG_PIN, OUTPUT);
  pinMode(ECHO_PIN, INPUT);

  pinMode(HOSTEL_TRIG_PIN, OUTPUT);
  pinMode(HOSTEL_ECHO_PIN, INPUT);

  pinMode(TOILET_TRIG_PIN, OUTPUT);
  pinMode(TOILET_ECHO_PIN, INPUT);

  // relays
  pinMode(HOSTEL_RELAY, OUTPUT);
  pinMode(TOILET_RELAY, OUTPUT);
  pinMode(PUMP_PIN, OUTPUT);

  digitalWrite(HOSTEL_RELAY, RELAY_OFF);
  digitalWrite(TOILET_RELAY, RELAY_OFF);
  digitalWrite(PUMP_PIN, PUMP_OFF);

  // flow sensors
  pinMode(INLET_FLOW_PIN, INPUT);
  pinMode(OUTLET_FLOW_PIN, INPUT);

  attachInterrupt(digitalPinToInterrupt(INLET_FLOW_PIN), inletISR, FALLING);
  attachInterrupt(digitalPinToInterrupt(OUTLET_FLOW_PIN), outletISR, FALLING);

  // leakage sensors
  pinMode(LEAK_INLET_PIN, INPUT);
  pinMode(LEAK_OUTLET_PIN, INPUT);

  attachInterrupt(digitalPinToInterrupt(LEAK_INLET_PIN), leakInISR, FALLING);
  attachInterrupt(digitalPinToInterrupt(LEAK_OUTLET_PIN), leakOutISR, FALLING);

  Serial.println("SYSTEM RUNNING WITH LCD");

  // WiFi setup for database upload
  WiFi.begin(WIFI_SSID, WIFI_PASSWORD);
  Serial.print("Connecting to WiFi");
  unsigned long wifiStart = millis();
  while (WiFi.status() != WL_CONNECTED && millis() - wifiStart < 15000) {
    delay(500);
    Serial.print('.');
  }
  if (WiFi.status() == WL_CONNECTED) {
    Serial.println();
    Serial.print("WiFi connected: ");
    Serial.println(WiFi.localIP());
  } else {
    Serial.println();
    Serial.println("WiFi connect failed");
  }
}

// =====================
// ULTRASONIC
// =====================
float readDistance(int trig, int echo) {

  digitalWrite(trig, LOW);
  delayMicroseconds(2);

  digitalWrite(trig, HIGH);
  delayMicroseconds(10);

  digitalWrite(trig, LOW);

  long duration = pulseIn(echo, HIGH, 30000);

  return (duration * 0.0343) / 2.0;
}

// =====================
// TANK LEVEL
// =====================
float getTankPercent() {

  float d = readDistance(TRIG_PIN, ECHO_PIN);

  float h = TANK_HEIGHT_CM - d;

  float percent = (h / TANK_HEIGHT_CM) * 100.0;

  if (percent < 0) percent = 0;
  if (percent > 100) percent = 100;

  return percent;
}

// =====================
// FLOW
// =====================
void calculateFlow() {

  unsigned long now = millis();

  float elapsed = (now - lastFlowTime) / 1000.0;

  if (elapsed <= 0) return;

  noInterrupts();

  int inP = inletPulses;
  int outP = outletPulses;

  inletPulses = 0;
  outletPulses = 0;

  interrupts();

  float rawIn = (inP / elapsed) / 7.5;
  float rawOut = (outP / elapsed) / 7.5;

  inletFlowLPM = (rawIn < MIN_FLOW) ? 0 : rawIn;
  outletFlowLPM = (rawOut < MIN_FLOW) ? 0 : rawOut;

  lastFlowTime = now;
}

// =====================
// LEAK DETECTION
// =====================
void calculateLeakage() {

  noInterrupts();

  int inP = leakInPulses;
  int outP = leakOutPulses;

  leakInPulses = 0;
  leakOutPulses = 0;

  interrupts();

  unsigned long now = millis();
  float elapsed = (now - lastLeakTime) / 1000.0;
  if (elapsed <= 0) elapsed = 0.1;
  lastLeakTime = now;

  float rawS1 = (inP / elapsed) / 7.5;
  float rawS2 = (outP / elapsed) / 7.5;
  sensor1FlowLPM = (rawS1 < MIN_FLOW) ? 0 : rawS1;
  sensor2FlowLPM = (rawS2 < MIN_FLOW) ? 0 : rawS2;

  if (inP == 0) {
    leakEfficiency = 100;
    leakStatus = "NO FLOW";
    return;
  }

  leakEfficiency = ((float)outP / (float)inP) * 100.0;

  leakRawDetected = (leakEfficiency < LEAK_THRESHOLD);

  if (leakRawDetected) {

    if (leakStartTime == 0) {
      leakStartTime = millis();
    }

    if (millis() - leakStartTime >= LEAK_CONFIRM_TIME) {
      leakStatus = "LEAK CONFIRMED";
    } else {
      leakStatus = "CHECKING...";
    }

  } else {
    leakStartTime = 0;
    leakStatus = "NORMAL";
  }
}

// =====================
// LINE CONTROL
// =====================
void controlLines() {

  float HOSTEL = readDistance(HOSTEL_TRIG_PIN, HOSTEL_ECHO_PIN);

  float toilet = readDistance(TOILET_TRIG_PIN, TOILET_ECHO_PIN);

  hostelValveOpen = (HOSTEL > 0 && HOSTEL <= limitDistance);
  toiletValveOpen = (toilet > 0 && toilet <= limitDistance);

  digitalWrite(HOSTEL_RELAY, hostelValveOpen ? RELAY_ON : RELAY_OFF);
  digitalWrite(TOILET_RELAY, toiletValveOpen ? RELAY_ON : RELAY_OFF);
}

// =====================
// PUMP CONTROL
// =====================
void controlPump(float percent) {

  if (percent <= LOW_LEVEL && !pumpState) {

    pumpState = true;

    digitalWrite(PUMP_PIN, PUMP_ON);

    Serial.println("PUMP ON");
  }

  else if (percent >= HIGH_LEVEL && pumpState) {

    pumpState = false;

    digitalWrite(PUMP_PIN, PUMP_OFF);

    Serial.println("PUMP OFF");
  }
}

// =====================
// LCD UPDATE
// =====================
void updateLCD(float tankLevel) {

  if (millis() - lastLCDChange < 3000) return;

  lastLCDChange = millis();

  lcd.clear();

  switch (lcdPage) {

    // PAGE 1
    case 0:

      lcd.setCursor(0, 0);
      lcd.print("TANK LEVEL");

      lcd.setCursor(0, 1);
      lcd.print("Level: ");
      lcd.print(tankLevel, 1);
      lcd.print("%");

      lcd.setCursor(0, 2);
      lcd.print("Pump: ");
      lcd.print(pumpState ? "ON " : "OFF");

      break;

    // PAGE 2
    case 1:

      lcd.setCursor(0, 0);
      lcd.print("WATER INLET");

      lcd.setCursor(0, 1);
      lcd.print("Flow:");
      lcd.print(inletFlowLPM, 1);
      lcd.print(" L/m");

      break;

    // PAGE 3
    case 2:

      lcd.setCursor(0, 0);
      lcd.print("WATER OUTLET");

      lcd.setCursor(0, 1);
      lcd.print("Flow:");
      lcd.print(outletFlowLPM, 1);
      lcd.print(" L/m");

      break;

    // PAGE 4
    case 3:

      lcd.setCursor(0, 0);
      lcd.print("LEAKAGE STATUS");

      lcd.setCursor(0, 1);
      lcd.print(leakStatus);

      lcd.setCursor(0, 2);
      lcd.print("Eff:");
      lcd.print(leakEfficiency, 1);
      lcd.print("%");

      break;
  }

  lcdPage++;

  if (lcdPage > 3) {
    lcdPage = 0;
  }
}

// =====================
// LOOP
// =====================
void sendReadingToServer(float tankLevel) {
  if (WiFi.status() != WL_CONNECTED) return;
  if (millis() - lastSendTime < SEND_INTERVAL) return;
  lastSendTime = millis();
  if (strlen(SERVER_URL) == 0) return;

  float waterLevelCm = (tankLevel / 100.0) * TANK_HEIGHT_CM;

  HTTPClient http;
  http.begin(SERVER_URL);
  http.addHeader("Content-Type", "application/x-www-form-urlencoded");

  String payload = "water_level_cm=" + String(waterLevelCm, 2);
  payload += "&water_level_percent=" + String(tankLevel, 2);
  payload += "&inlet_flow_lpm=" + String(inletFlowLPM, 2);
  payload += "&outlet_flow_lpm=" + String(outletFlowLPM, 2);
  payload += "&sensor_1_flow_lpm=" + String(sensor1FlowLPM, 2);
  payload += "&sensor_2_flow_lpm=" + String(sensor2FlowLPM, 2);
  payload += "&pump_status=" + String(pumpState ? "ON" : "OFF");

  // Report valve states using tracked variables (reliable, no digitalRead on output pins)
  payload += "&hostel_valve=" + String(hostelValveOpen ? "OPEN" : "CLOSED");
  payload += "&toilet_valve=" + String(toiletValveOpen ? "OPEN" : "CLOSED");

  // Send leakage status from ESP32's own detection logic
  payload += "&leak_status=" + leakStatus;
  payload += "&leak_efficiency=" + String(leakEfficiency, 1);

  int httpCode = http.POST(payload);
  if (httpCode > 0) {
    Serial.print("POST ");
    Serial.print(httpCode);
    Serial.print(" ");
    Serial.println(http.getString());
  } else {
    Serial.print("POST failed: ");
    Serial.println(http.errorToString(httpCode));
  }
  http.end();
}

void loop() {

  controlLines();

  float tankLevel = getTankPercent();

  controlPump(tankLevel);

  calculateFlow();

  calculateLeakage();

  updateLCD(tankLevel);

  sendReadingToServer(tankLevel);

  // SERIAL MONITOR
  Serial.println("================================");

  Serial.print("Tank Level: ");
  Serial.print(tankLevel);
  Serial.println("%");

  Serial.print("Pump: ");
  Serial.println(pumpState ? "ON" : "OFF");

  Serial.println("----- WATER ENTERING -----");

  Serial.print("Inlet Flow: ");
  Serial.print(inletFlowLPM);
  Serial.println(" L/min");

  Serial.println("----- WATER LEAVING -----");

  Serial.print("Outlet Flow: ");
  Serial.print(outletFlowLPM);
  Serial.println(" L/min");

  Serial.println("----- LEAK STATUS -----");

  Serial.print("Status: ");
  Serial.println(leakStatus);

  Serial.print("Efficiency: ");
  Serial.print(leakEfficiency);
  Serial.println("%");

  Serial.println("================================");

  delay(500);
}