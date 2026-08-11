# Master India Flutter

Native Flutter Android application for plant weighing, inventory, and dispatch.

## Included workflows

- Remembered staff login and logout
- Live API master data and online inventory persistence
- Local SQLite backup of weighing records
- Bluetooth Classic scale with continuous live gross weight
- Bluetooth TSPL and ESC/POS text-label printing (75 x 75 mm)
- Truck Entry and Truck Exit with receipt-based vehicle details
- Scrap, dross, line output, coil dispatch, and baby inward weighing
- Camera barcode scanning and Bluetooth HID scanner input
- Inventory PDF download
- Fullscreen landscape tablet interface

## Build

Use Flutter 3.44 or later and Java 17 or later.

```powershell
flutter pub get
flutter analyze
flutter test
flutter build apk --release
```

The Android hardware channel is implemented in `MainActivity.kt`. No WebView is used.
