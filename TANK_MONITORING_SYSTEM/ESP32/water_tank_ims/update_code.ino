#include <Wire.h>
#include <LiquidCrystal_I2C.h>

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
#define KITCHEN_TRIG_PIN 18
#define KITCHEN_ECHO_PIN 19

#define TOILET_TRIG_PIN 4
#define TOILET_ECHO_PIN 5

// =====================
// RELAYS
// =====================
#define KITCHEN_RELAY 26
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

bool pumpState = false;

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

  pinMode(KITCHEN_TRIG_PIN, OUTPUT);
  pinMode(KITCHEN_ECHO_PIN, INPUT);

  pinMode(TOILET_TRIG_PIN, OUTPUT);
  pinMode(TOILET_ECHO_PIN, INPUT);

  // relays
  pinMode(KITCHEN_RELAY, OUTPUT);
  pinMode(TOILET_RELAY, OUTPUT);
  pinMode(PUMP_PIN, OUTPUT);

  digitalWrite(KITCHEN_RELAY, RELAY_OFF);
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

  float kitchen = readDistance(KITCHEN_TRIG_PIN, KITCHEN_ECHO_PIN);

  float toilet = readDistance(TOILET_TRIG_PIN, TOILET_ECHO_PIN);

  digitalWrite(KITCHEN_RELAY,
               (kitchen > 0 && kitchen <= limitDistance)
               ? RELAY_ON : RELAY_OFF);

  digitalWrite(TOILET_RELAY,
               (toilet > 0 && toilet <= limitDistance)
               ? RELAY_ON : RELAY_OFF);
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
void loop() {

  controlLines();

  float tankLevel = getTankPercent();

  controlPump(tankLevel);

  calculateFlow();

  calculateLeakage();

  updateLCD(tankLevel);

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