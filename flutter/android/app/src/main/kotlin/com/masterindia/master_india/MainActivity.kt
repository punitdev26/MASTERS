package com.masterindia.master_india

import android.Manifest
import android.bluetooth.BluetoothAdapter
import android.bluetooth.BluetoothDevice
import android.bluetooth.BluetoothSocket
import android.content.BroadcastReceiver
import android.content.ContentValues
import android.content.Context
import android.content.Intent
import android.content.IntentFilter
import android.content.pm.PackageManager
import android.os.Build
import android.os.Bundle
import android.os.Environment
import android.os.Handler
import android.os.Looper
import android.provider.MediaStore
import android.util.Base64
import android.view.View
import io.flutter.embedding.android.FlutterActivity
import io.flutter.embedding.engine.FlutterEngine
import io.flutter.plugin.common.EventChannel
import io.flutter.plugin.common.MethodCall
import io.flutter.plugin.common.MethodChannel
import java.io.ByteArrayOutputStream
import java.io.File
import java.io.FileOutputStream
import java.io.InputStream
import java.nio.charset.StandardCharsets
import java.util.Locale
import java.util.UUID
import java.util.concurrent.Executors
import java.util.regex.Pattern
import kotlin.math.abs
import kotlin.math.max
import kotlin.math.roundToInt

class MainActivity : FlutterActivity(), MethodChannel.MethodCallHandler, EventChannel.StreamHandler {
    companion object {
        private const val METHOD_CHANNEL = "master_india/hardware"
        private const val EVENT_CHANNEL = "master_india/hardware/events"
        private const val PREFS = "master_india_flutter_hardware"
        private const val BLUETOOTH_PERMISSION = 4101
        private val SPP_UUID: UUID = UUID.fromString("00001101-0000-1000-8000-00805F9B34FB")
        private val KG_WEIGHT = Pattern.compile("([-+]?\\s*\\d+(?:[.,]\\d+)?)\\s*(?:kg|kgs|kilogram)", Pattern.CASE_INSENSITIVE)
        private val ANY_NUMBER = Pattern.compile("[-+]?\\s*\\d+(?:[.,]\\d+)?")
    }

    private val executor = Executors.newCachedThreadPool()
    private val adapter: BluetoothAdapter? by lazy { BluetoothAdapter.getDefaultAdapter() }
    private val prefs by lazy { getSharedPreferences(PREFS, Context.MODE_PRIVATE) }
    @Volatile private var scaleSocket: BluetoothSocket? = null
    @Volatile private var printerSocket: BluetoothSocket? = null
    @Volatile private var scannerSocket: BluetoothSocket? = null
    @Volatile private var liveWeight = 0.0
    @Volatile private var scaleConnecting = false
    @Volatile private var printerConnecting = false
    @Volatile private var scannerConnecting = false
    private var eventSink: EventChannel.EventSink? = null
    private var pendingPermissionResult: MethodChannel.Result? = null
    private var discoveryResult: MethodChannel.Result? = null
    private val discoveredDevices = linkedMapOf<String, BluetoothDevice>()
    private val discoveryHandler = Handler(Looper.getMainLooper())

    private val receiver = object : BroadcastReceiver() {
        override fun onReceive(context: Context?, intent: Intent?) {
            when (intent?.action) {
                BluetoothAdapter.ACTION_STATE_CHANGED -> {
                    if (intent.getIntExtra(BluetoothAdapter.EXTRA_STATE, BluetoothAdapter.ERROR) == BluetoothAdapter.STATE_ON) autoConnect()
                }
                BluetoothDevice.ACTION_ACL_CONNECTED -> autoConnect()
                BluetoothDevice.ACTION_ACL_DISCONNECTED -> {
                    val device = if (Build.VERSION.SDK_INT >= 33) intent.getParcelableExtra(BluetoothDevice.EXTRA_DEVICE, BluetoothDevice::class.java) else @Suppress("DEPRECATION") intent.getParcelableExtra(BluetoothDevice.EXTRA_DEVICE)
                    val address = device?.address ?: return
                    if (address == prefs.getString("scale_address", "")) {
                        close(scaleSocket); scaleSocket = null; emit("scale", false, device.name ?: address, null)
                    }
                    if (address == prefs.getString("printer_address", "")) {
                        close(printerSocket); printerSocket = null; emit("printer", false, device.name ?: address, null)
                    }
                    if (address == prefs.getString("scanner_address", "")) {
                        close(scannerSocket); scannerSocket = null; emit("scanner", false, device.name ?: address, null)
                    }
                }
                BluetoothDevice.ACTION_FOUND -> {
                    val device = if (Build.VERSION.SDK_INT >= 33) intent.getParcelableExtra(BluetoothDevice.EXTRA_DEVICE, BluetoothDevice::class.java) else @Suppress("DEPRECATION") intent.getParcelableExtra(BluetoothDevice.EXTRA_DEVICE)
                    if (device != null) discoveredDevices[device.address] = device
                }
                BluetoothAdapter.ACTION_DISCOVERY_FINISHED -> finishDiscovery()
            }
        }
    }

    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        immersive()
        val filter = IntentFilter(BluetoothAdapter.ACTION_STATE_CHANGED).apply {
            addAction(BluetoothDevice.ACTION_ACL_CONNECTED)
            addAction(BluetoothDevice.ACTION_ACL_DISCONNECTED)
            addAction(BluetoothDevice.ACTION_FOUND)
            addAction(BluetoothAdapter.ACTION_DISCOVERY_FINISHED)
        }
        if (Build.VERSION.SDK_INT >= 33) registerReceiver(receiver, filter, Context.RECEIVER_NOT_EXPORTED) else registerReceiver(receiver, filter)
    }

    override fun configureFlutterEngine(flutterEngine: FlutterEngine) {
        super.configureFlutterEngine(flutterEngine)
        MethodChannel(flutterEngine.dartExecutor.binaryMessenger, METHOD_CHANNEL).setMethodCallHandler(this)
        EventChannel(flutterEngine.dartExecutor.binaryMessenger, EVENT_CHANNEL).setStreamHandler(this)
    }

    override fun onMethodCall(call: MethodCall, result: MethodChannel.Result) {
        when (call.method) {
            "pairedDevices" -> pairedDevices(call.argument<String>("role") ?: "scale", result)
            "nearbyDevices" -> nearbyDevices(call.argument<String>("role") ?: "scanner", result)
            "connect" -> {
                val role = call.argument<String>("role") ?: return result.error("ARGUMENT", "Device role is required", null)
                val address = call.argument<String>("address") ?: return result.error("ARGUMENT", "Device address is required", null)
                if (!ensureBluetoothPermission(result)) return
                prefs.edit().putString("${role}_address", address).apply()
                connect(role, address, false)
                result.success(null)
            }
            "disconnect" -> {
                val role = call.argument<String>("role") ?: "scale"
                when (role) {
                    "scale" -> { close(scaleSocket); scaleSocket = null; liveWeight = 0.0 }
                    "scanner" -> { close(scannerSocket); scannerSocket = null }
                    else -> { close(printerSocket); printerSocket = null }
                }
                prefs.edit().remove("${role}_address").apply()
                emit(role, false, "", null)
                result.success(null)
            }
            "printLabel" -> printLabel(call.arguments as? Map<*, *> ?: emptyMap<Any, Any>(), result)
            "savePdf" -> savePdf(call, result)
            "status" -> result.success(status())
            "autoConnect" -> { autoConnect(); result.success(null) }
            else -> result.notImplemented()
        }
    }

    private fun pairedDevices(role: String, result: MethodChannel.Result) {
        if (!ensureBluetoothPermission(result)) return
        if (adapter == null) return result.error("UNSUPPORTED", "Bluetooth is not supported on this tablet", null)
        if (adapter?.isEnabled != true) return result.error("BLUETOOTH_OFF", "Enable Bluetooth and try again", null)
        try {
            val saved = prefs.getString("${role}_address", "")
            val rows = adapter!!.bondedDevices.sortedBy { it.name ?: it.address }.map {
                mapOf("name" to (it.name ?: "Bluetooth device"), "address" to it.address, "saved" to (it.address == saved))
            }
            result.success(rows)
        } catch (error: SecurityException) {
            result.error("PERMISSION", "Bluetooth permission is required", null)
        }
    }

    private fun nearbyDevices(role: String, result: MethodChannel.Result) {
        if (!ensureBluetoothPermission(result)) return
        if (adapter == null) return result.error("UNSUPPORTED", "Bluetooth is not supported on this tablet", null)
        if (adapter?.isEnabled != true) return result.error("BLUETOOTH_OFF", "Enable Bluetooth and try again", null)
        if (discoveryResult != null) return result.error("DISCOVERY_BUSY", "Bluetooth search is already running", null)
        try {
            discoveredDevices.clear()
            adapter!!.bondedDevices.forEach { discoveredDevices[it.address] = it }
            discoveryResult = result
            adapter!!.cancelDiscovery()
            if (!adapter!!.startDiscovery()) {
                finishDiscovery()
                return
            }
            discoveryHandler.postDelayed({ finishDiscovery() }, 7000)
        } catch (error: SecurityException) {
            discoveryResult = null
            result.error("PERMISSION", "Bluetooth scan permission is required", null)
        }
    }

    private fun finishDiscovery() {
        val result = discoveryResult ?: return
        discoveryResult = null
        discoveryHandler.removeCallbacksAndMessages(null)
        try { adapter?.cancelDiscovery() } catch (_: Exception) {}
        val saved = prefs.getString("scanner_address", "")
        val rows = discoveredDevices.values.sortedBy { it.name ?: it.address }.map {
            mapOf(
                "name" to (try { it.name } catch (_: SecurityException) { null } ?: "Bluetooth device"),
                "address" to it.address,
                "saved" to (it.address == saved)
            )
        }
        result.success(rows)
    }

    private fun ensureBluetoothPermission(result: MethodChannel.Result): Boolean {
        if (Build.VERSION.SDK_INT < 31 || checkSelfPermission(Manifest.permission.BLUETOOTH_CONNECT) == PackageManager.PERMISSION_GRANTED) return true
        pendingPermissionResult = result
        requestPermissions(arrayOf(Manifest.permission.BLUETOOTH_CONNECT, Manifest.permission.BLUETOOTH_SCAN), BLUETOOTH_PERMISSION)
        return false
    }

    override fun onRequestPermissionsResult(requestCode: Int, permissions: Array<out String>, grantResults: IntArray) {
        super.onRequestPermissionsResult(requestCode, permissions, grantResults)
        if (requestCode == BLUETOOTH_PERMISSION) {
            if (grantResults.isNotEmpty() && grantResults.all { it == PackageManager.PERMISSION_GRANTED }) pendingPermissionResult?.success(null)
            else pendingPermissionResult?.error("PERMISSION", "Bluetooth permission is required", null)
            pendingPermissionResult = null
        }
    }

    private fun autoConnect() {
        if (!hasBluetoothPermission() || adapter?.isEnabled != true) return
        prefs.getString("scale_address", "")?.takeIf { it.isNotBlank() }?.let { if (scaleSocket?.isConnected != true) connect("scale", it, true) }
        prefs.getString("printer_address", "")?.takeIf { it.isNotBlank() }?.let { if (printerSocket?.isConnected != true) connect("printer", it, true) }
        prefs.getString("scanner_address", "")?.takeIf { it.isNotBlank() }?.let { if (scannerSocket?.isConnected != true) connect("scanner", it, true) }
    }

    private fun connect(role: String, address: String, automatic: Boolean) {
        if (!hasBluetoothPermission() || adapter?.isEnabled != true) return
        when (role) {
            "scale" -> { if (scaleConnecting || scaleSocket?.isConnected == true) return; scaleConnecting = true }
            "scanner" -> { if (scannerConnecting || scannerSocket?.isConnected == true) return; scannerConnecting = true }
            else -> { if (printerConnecting || printerSocket?.isConnected == true) return; printerConnecting = true }
        }
        executor.execute {
            var socket: BluetoothSocket? = null
            try {
                adapter?.cancelDiscovery()
                val device = adapter!!.getRemoteDevice(address)
                socket = try {
                    device.createRfcommSocketToServiceRecord(SPP_UUID).also { it.connect() }
                } catch (_: Exception) {
                    close(socket)
                    device.createInsecureRfcommSocketToServiceRecord(SPP_UUID).also { it.connect() }
                }
                val name = device.name ?: address
                if (role == "scale") {
                    close(scaleSocket); scaleSocket = socket
                    emit("scale", true, name, liveWeight)
                    readScale(socket, name)
                } else if (role == "scanner") {
                    close(scannerSocket); scannerSocket = socket
                    emit("scanner", true, name, null)
                    readScanner(socket, name)
                } else {
                    close(printerSocket); printerSocket = socket
                    prefs.edit().putString("printer_language", detectPrinterLanguage(name)).apply()
                    emit("printer", true, name, null)
                }
            } catch (_: Exception) {
                close(socket)
                when (role) {
                    "scale" -> scaleSocket = null
                    "scanner" -> scannerSocket = null
                    else -> printerSocket = null
                }
                emit(role, false, if (automatic) "Saved device unavailable" else "Unable to connect", null)
            } finally {
                when (role) {
                    "scale" -> scaleConnecting = false
                    "scanner" -> scannerConnecting = false
                    else -> printerConnecting = false
                }
            }
        }
    }

    private fun readScanner(socket: BluetoothSocket, deviceName: String) {
        val line = ByteArrayOutputStream()
        try {
            val input = socket.inputStream
            val buffer = ByteArray(256)
            while (socket.isConnected) {
                val count = input.read(buffer)
                if (count < 0) break
                for (index in 0 until count) {
                    val value = buffer[index].toInt() and 0xff
                    if (value == 10 || value == 13 || value == 9) {
                        emitBarcode(line, deviceName)
                    } else if (value in 32..126) {
                        if (line.size() < 512) line.write(value) else line.reset()
                    }
                }
                if (line.size() > 0 && input.available() == 0) {
                    Thread.sleep(40)
                    if (input.available() == 0) emitBarcode(line, deviceName)
                }
            }
        } catch (_: Exception) {
        } finally {
            if (scannerSocket == socket) scannerSocket = null
            close(socket)
            emit("scanner", false, deviceName, null)
        }
    }

    private fun emitBarcode(line: ByteArrayOutputStream, deviceName: String) {
        if (line.size() == 0) return
        val barcode = line.toString("US-ASCII").trim()
        line.reset()
        if (barcode.isEmpty()) return
        val event = mutableMapOf<String, Any>(
            "role" to "scanner", "connected" to true, "device" to deviceName, "barcode" to barcode
        )
        runOnUiThread { eventSink?.success(event) }
    }

    private fun readScale(socket: BluetoothSocket, deviceName: String) {
        val line = ByteArrayOutputStream()
        try {
            val input = socket.inputStream
            val buffer = ByteArray(256)
            while (socket.isConnected) {
                val count = input.read(buffer)
                if (count < 0) break
                for (index in 0 until count) {
                    val value = buffer[index].toInt() and 0xff
                    if (value == 10 || value == 13) {
                        if (line.size() > 0) { parseWeight(line.toString("US-ASCII"), deviceName); line.reset() }
                    } else if (value in 32..126) {
                        if (line.size() < 512) line.write(value) else line.reset()
                    }
                }
                if (line.size() > 0 && input.available() == 0) {
                    parseWeight(line.toString("US-ASCII"), deviceName)
                    line.reset()
                }
            }
        } catch (_: Exception) {
        } finally {
            if (scaleSocket == socket) scaleSocket = null
            close(socket)
            emit("scale", false, deviceName, null)
        }
    }

    private fun parseWeight(message: String, deviceName: String) {
        val clean = message.trim()
        if (clean.isEmpty()) return
        var value: Double? = null
        val unitMatcher = KG_WEIGHT.matcher(clean)
        while (unitMatcher.find()) value = number(unitMatcher.group(1))
        if (value == null) {
            val matcher = ANY_NUMBER.matcher(clean)
            while (matcher.find()) value = number(matcher.group())
        }
        if (value != null && value!!.isFinite() && abs(value!!) < 100000000) {
            liveWeight = max(0.0, value!!)
            emit("scale", true, deviceName, liveWeight)
        }
    }

    private fun number(value: String?): Double? = value?.replace(" ", "")?.replace(',', '.')?.toDoubleOrNull()

    private fun printLabel(row: Map<*, *>, result: MethodChannel.Result) {
        val socket = printerSocket
        if (socket?.isConnected != true) return result.error("PRINTER_OFFLINE", "Connect a printer before printing", null)
        executor.execute {
            try {
                val config = row["labelConfig"] as? Map<*, *>
                val configuredLanguage = safe(config?.get("printerLanguage")).uppercase(Locale.US)
                val language = if (configuredLanguage in listOf("TSPL", "ESC_POS")) configuredLanguage
                    else prefs.getString("printer_language", "TSPL") ?: "TSPL"
                val commandTemplate = config?.get("commandTemplate")?.toString() ?: ""
                val hasWebLayout = (config?.get("fields") as? List<*>).orEmpty().any { item ->
                    val field = item as? Map<*, *> ?: return@any false
                    field["x"] != null || field["y"] != null || field["width"] != null ||
                        field["fontSize"] != null || safe(field["alignment"]).isNotBlank()
                }
                val bytes = if (language == "TSPL" && commandTemplate.isNotBlank() && !hasWebLayout)
                    renderCommandTemplate(commandTemplate, row)
                else if (language == "ESC_POS") escPos(row)
                else tspl(row)
                socket.outputStream.write(bytes); socket.outputStream.flush()
                runOnUiThread { result.success(null) }
            } catch (error: Exception) {
                close(printerSocket); printerSocket = null; emit("printer", false, "", null)
                runOnUiThread { result.error("PRINT_FAILED", "Printing failed. Reconnect the printer.", null) }
            }
        }
    }

    private fun renderCommandTemplate(template: String, row: Map<*, *>): ByteArray {
        var rendered = template.replace("\\r\\n", "\r\n").replace("\\n", "\r\n")
        val values = mutableMapOf<String, String>()
        row.forEach { (key, value) ->
            if (key != null && key != "labelConfig") values[key.toString()] = safe(value)
        }
        values["barcode"] = safe(row["id"])
        values["barcode_string"] = safe(row["id"])
        values["coil_id"] = safe(row["id"])
        values["mother_coil_id"] = safe(row["invoice"])
        values["parent_coil_id"] = safe(row["invoice"])
        values["source_coil_id"] = safe(row["invoice"])
        values.putIfAbsent("parameter", safe(row["variant"]))
        values.putIfAbsent("product_parameter", safe(row["variant"]))
        values.putIfAbsent("baby_product_parameter", safe(row["variant"]))
        values["gross_weight"] = safe(row["gross"])
        values["grossWeight"] = safe(row["gross"])
        values["grossWeightKg"] = safe(row["gross"])
        values["tare_weight"] = safe(row["tare"])
        values["tareWeight"] = safe(row["tare"])
        values["net_weight"] = safe(row["net"])
        values["netWeight"] = safe(row["net"])
        values["netWeightKg"] = safe(row["net"])
        values["net_weigh"] = safe(row["net"])
        values["actual_net_weight"] = safe(row["net"])
        values.forEach { (key, value) ->
            val escaped = Regex.escape(key)
            rendered = rendered
                .replace(Regex("\\{\\{\\s*$escaped\\s*}}", RegexOption.IGNORE_CASE), value)
                .replace(Regex("\\{\\s*$escaped\\s*}", RegexOption.IGNORE_CASE), value)
                .replace(Regex("\\[\\s*$escaped\\s*]", RegexOption.IGNORE_CASE), value)
                .replace(Regex("%$escaped%", RegexOption.IGNORE_CASE), value)
        }
        if (!rendered.endsWith("\r\n")) rendered += "\r\n"
        return rendered.toByteArray(StandardCharsets.US_ASCII)
    }

    private fun savePdf(call: MethodCall, result: MethodChannel.Result) {
        val filename = call.argument<String>("filename") ?: "Master-India-Inventory.pdf"
        val encoded = call.argument<String>("data") ?: return result.error("ARGUMENT", "PDF data is required", null)
        executor.execute {
            try {
                val bytes = Base64.decode(encoded, Base64.DEFAULT)
                if (Build.VERSION.SDK_INT >= 29) {
                    val values = ContentValues().apply {
                        put(MediaStore.Downloads.DISPLAY_NAME, filename)
                        put(MediaStore.Downloads.MIME_TYPE, "application/pdf")
                        put(MediaStore.Downloads.RELATIVE_PATH, Environment.DIRECTORY_DOWNLOADS)
                        put(MediaStore.Downloads.IS_PENDING, 1)
                    }
                    val uri = contentResolver.insert(MediaStore.Downloads.EXTERNAL_CONTENT_URI, values)
                        ?: throw IllegalStateException("Unable to create the PDF file")
                    contentResolver.openOutputStream(uri)?.use { it.write(bytes) }
                        ?: throw IllegalStateException("Unable to write the PDF file")
                    values.clear()
                    values.put(MediaStore.Downloads.IS_PENDING, 0)
                    contentResolver.update(uri, values, null, null)
                } else {
                    val directory = getExternalFilesDir(Environment.DIRECTORY_DOWNLOADS)
                        ?: throw IllegalStateException("Downloads folder is unavailable")
                    FileOutputStream(File(directory, filename)).use { it.write(bytes) }
                }
                runOnUiThread { result.success(null) }
            } catch (error: Exception) {
                runOnUiThread { result.error("PDF_SAVE_FAILED", error.message ?: "Unable to save PDF", null) }
            }
        }
    }

    private fun tspl(row: Map<*, *>): ByteArray {
        val configuredFields = printFields(row, configuredOnly = true)
        if (configuredFields.isNotEmpty()) return tsplWebLayout(row, configuredFields)

        val barcode = safe(row["id"]).take(80)
        val barcodeNarrow = if ((barcode.length + 5) * 22 <= 530) 2 else 1
        val barcodeWidth = (barcode.length + 5) * 11 * barcodeNarrow
        val barcodeX = maxOf(35, 300 - barcodeWidth / 2)
        val barcodeTextFont = if (barcode.length > 40) "2" else "3"
        val barcodeTextWidth = barcode.length * if (barcodeTextFont == "2") 8 else 12
        val barcodeTextX = maxOf(20, 300 - barcodeTextWidth / 2)
        val barcodeTextY = if (barcodeWidth <= 530) 505 else 548
        val fields = printFields(row).take(7)
        val formatName = labelFormatName(row).take(36)
        val alignment = labelAlignment(row)
        val fieldStep = if (fields.size > 5) 31 else 39
        val commands = StringBuilder()
        commands.append("SIZE 75 mm,75 mm\r\nGAP 2 mm,0 mm\r\nDIRECTION 1\r\nCLS\r\n")
        commands.append("BOX 20,20,580,575,3\r\n")
        commands.append("TEXT 155,38,\"3\",0,2,2,\"MASTER INDIA\"\r\n")
        commands.append("TEXT ${textX(formatName, "center", 8)},88,\"2\",0,1,1,\"$formatName\"\r\n")
        commands.append("BAR 35,118,530,2\r\n")
        fields.forEachIndexed { index, field ->
            val fontSize = field.fontSize ?: if (fields.size > 5) 14.0 else 20.0
            val font = if (fontSize <= 12) "1" else if (fontSize <= 18) "2" else "3"
            val scale = if (fontSize >= 28) 2 else 1
            val charWidth = (if (font == "1") 6 else if (font == "2") 8 else 12) * scale
            val lineLimit = maxOf(12, 520 / maxOf(1, charWidth))
            val line = "${field.label} ${field.value}".trim().take(lineLimit)
            val fieldAlignment = field.alignment.ifBlank { alignment }
            val x = field.x ?: textX(line, fieldAlignment, charWidth)
            val y = field.y ?: (138 + index * fieldStep)
            commands.append("TEXT $x,$y,\"$font\",0,$scale,$scale,\"$line\"\r\n")
            if (field.bold) commands.append("TEXT ${x + 1},$y,\"$font\",0,$scale,$scale,\"$line\"\r\n")
        }
        commands.append("BAR 35,365,530,2\r\n")
        if (barcodeWidth <= 530) {
            commands.append("BARCODE $barcodeX,390,\"128\",95,0,0,$barcodeNarrow,2,\"$barcode\"\r\n")
        } else {
            commands.append("QRCODE 220,380,L,4,A,0,M2,S7,\"$barcode\"\r\n")
        }
        commands.append("TEXT $barcodeTextX,$barcodeTextY,\"$barcodeTextFont\",0,1,1,\"$barcode\"\r\n")
        commands.append("PRINT 1,1\r\n")
        return commands.toString().toByteArray(StandardCharsets.US_ASCII)
    }

    private fun tsplWebLayout(row: Map<*, *>, fields: List<LabelPrintField>): ByteArray {
        val config = row["labelConfig"] as? Map<*, *>
        val size = labelSize(config)
        val widthDots = size.first * 8
        val heightDots = size.second * 8
        val commands = StringBuilder()
        commands.append("SIZE ${size.first} mm,${size.second} mm\r\nGAP 2 mm,0 mm\r\nDENSITY 12\r\nSPEED 3\r\nDIRECTION 1\r\nREFERENCE 0,0\r\nCODEPAGE UTF-8\r\nCLS\r\n")
        val borderStyle = safe(config?.get("borderStyle")).lowercase(Locale.US)
        val borderWidth = config?.get("borderWidth")?.toString()?.toIntOrNull()?.coerceIn(1, 5) ?: 1
        if (borderStyle.isNotBlank() && borderStyle != "none") {
            commands.append("BOX 2,2,${widthDots - 3},${heightDots - 3},$borderWidth\r\n")
        }

        fields.forEachIndexed { index, field ->
            val x = webCoordinate(field.x, widthDots) ?: 24
            val y = webCoordinate(field.y, heightDots) ?: (28 + index * 48)
            val width = (webCoordinate(field.width, widthDots) ?: widthDots - 48)
                .coerceIn(24, maxOf(24, widthDots - x))
            if (field.elementType == "barcode") {
                appendWebBarcode(commands, safe(row["id"]).take(24), field, x, y, width, widthDots)
            } else {
                appendWebText(commands, field, x, y, width, widthDots)
            }
        }
        commands.append("PRINT 1,1\r\n")
        return commands.toString().toByteArray(StandardCharsets.US_ASCII)
    }

    private fun appendWebText(
        commands: StringBuilder,
        field: LabelPrintField,
        x: Int,
        y: Int,
        width: Int,
        labelWidth: Int
    ) {
        val fontSize = field.fontSize ?: 14.0
        val font = when {
            fontSize <= 12 -> "1"
            fontSize <= 16 -> "2"
            fontSize <= 21 -> "3"
            fontSize <= 27 -> "4"
            else -> "5"
        }
        val charWidth = when (font) { "1" -> 8; "2" -> 12; "3" -> 16; "4" -> 24; else -> 32 }
        val text = "${field.label} ${field.value}".trim().take(maxOf(1, width / charWidth))
        val textWidth = text.length * charWidth
        val alignedX = when (field.alignment) {
            "center" -> x + maxOf(0, (width - textWidth) / 2)
            "right" -> x + maxOf(0, width - textWidth)
            else -> x
        }.coerceIn(0, maxOf(0, labelWidth - 8))
        commands.append("TEXT $alignedX,$y,\"$font\",0,1,1,\"$text\"\r\n")
        if (field.bold) commands.append("TEXT ${minOf(labelWidth - 8, alignedX + 1)},$y,\"$font\",0,1,1,\"$text\"\r\n")
    }

    private fun appendWebBarcode(
        commands: StringBuilder,
        barcode: String,
        field: LabelPrintField,
        x: Int,
        y: Int,
        width: Int,
        labelWidth: Int
    ) {
        if (barcode.isBlank()) return
        val available = maxOf(40, width)
        val narrow = 1
        val barcodeWidth = (barcode.length + 5) * 11
        val alignedBarcodeX = when (field.alignment) {
            "center" -> x + maxOf(0, (width - barcodeWidth) / 2)
            "right" -> x + maxOf(0, width - barcodeWidth)
            else -> x
        }.coerceIn(0, maxOf(0, labelWidth - 16))
        if ((barcode.length + 5) * 11 <= available) {
            commands.append("BARCODE $alignedBarcodeX,$y,\"128\",36,0,0,$narrow,2,\"$barcode\"\r\n")
        } else {
            commands.append("QRCODE $x,$y,L,3,A,0,M2,S7,\"$barcode\"\r\n")
        }
    }

    private fun labelSize(config: Map<*, *>?): Pair<Int, Int> {
        val parts = safe(config?.get("labelSize")).lowercase(Locale.US).split('x')
        val width = parts.getOrNull(0)?.trim()?.toIntOrNull()?.coerceIn(20, 118) ?: 75
        val height = parts.getOrNull(1)?.trim()?.toIntOrNull()?.coerceIn(20, 300) ?: 75
        return width to height
    }

    private fun webCoordinate(value: Int?, extent: Int): Int? {
        if (value == null) return null
        return if (value in 0..100) ((value / 100.0) * extent).roundToInt() else value
    }

    private fun escPos(row: Map<*, *>): ByteArray {
        val output = ByteArrayOutputStream()
        val barcode = safe(row["id"]).take(80)
        val fields = printFields(row).take(8)
        val alignment = when (labelAlignment(row)) { "center" -> 1; "right" -> 2; else -> 0 }
        output.write(byteArrayOf(0x1B, 0x40))
        output.write(byteArrayOf(0x1B, 0x61, 0x01))
        output.write(byteArrayOf(0x1B, 0x45, 0x01))
        output.write(byteArrayOf(0x1D, 0x21, 0x11))
        output.write("MASTER INDIA\n".toByteArray(StandardCharsets.US_ASCII))
        output.write(byteArrayOf(0x1D, 0x21, 0x00))
        output.write(byteArrayOf(0x1B, 0x45, 0x00))
        output.write("${labelFormatName(row)}\n".toByteArray(StandardCharsets.US_ASCII))
        output.write("------------------------------\n".toByteArray(StandardCharsets.US_ASCII))
        fields.filter { it.key != "id" && it.key != "barcode" }.forEach { field ->
            val fieldAlignment = when (field.alignment) { "center" -> 1; "right" -> 2; else -> alignment }
            val size = if ((field.fontSize ?: 16.0) >= 24) 0x11 else 0x00
            output.write(byteArrayOf(0x1B, 0x61, fieldAlignment.toByte()))
            output.write(byteArrayOf(0x1B, 0x45, (if (field.bold) 0x01 else 0x00).toByte()))
            output.write(byteArrayOf(0x1D, 0x21, size.toByte()))
            output.write("${field.label}: ${field.value}\n".toByteArray(StandardCharsets.US_ASCII))
        }
        output.write(byteArrayOf(0x1B, 0x45, 0x00))
        output.write(byteArrayOf(0x1D, 0x21, 0x00))
        output.write("\n".toByteArray(StandardCharsets.US_ASCII))
        output.write(byteArrayOf(0x1B, 0x61, 0x01))
        if (barcode.length <= 32) {
            output.write(byteArrayOf(0x1D, 0x48, 0x00))
            output.write(byteArrayOf(0x1D, 0x68, 0x50))
            output.write(byteArrayOf(0x1D, 0x77, 0x02))
            val code128 = "{B$barcode".toByteArray(StandardCharsets.US_ASCII)
            output.write(byteArrayOf(0x1D, 0x6B, 0x49, code128.size.toByte()))
            output.write(code128)
        } else {
            val qr = barcode.toByteArray(StandardCharsets.US_ASCII)
            output.write(byteArrayOf(0x1D, 0x28, 0x6B, 0x04, 0x00, 0x31, 0x41, 0x32, 0x00))
            output.write(byteArrayOf(0x1D, 0x28, 0x6B, 0x03, 0x00, 0x31, 0x43, 0x04))
            output.write(byteArrayOf(0x1D, 0x28, 0x6B, 0x03, 0x00, 0x31, 0x45, 0x31))
            val storedLength = qr.size + 3
            output.write(byteArrayOf(0x1D, 0x28, 0x6B, (storedLength % 256).toByte(), (storedLength / 256).toByte(), 0x31, 0x50, 0x30))
            output.write(qr)
            output.write(byteArrayOf(0x1D, 0x28, 0x6B, 0x03, 0x00, 0x31, 0x51, 0x30))
        }
        output.write("\n$barcode\n\n\n".toByteArray(StandardCharsets.US_ASCII))
        output.write(byteArrayOf(0x1B, 0x61, 0x00))
        output.write(byteArrayOf(0x1D, 0x56, 0x41, 0x10))
        return output.toByteArray()
    }

    private data class LabelPrintField(
        val key: String,
        val elementType: String,
        val label: String,
        val value: String,
        val fontSize: Double?,
        val bold: Boolean,
        val alignment: String,
        val x: Int?,
        val y: Int?,
        val width: Int?
    )

    private fun printFields(row: Map<*, *>, configuredOnly: Boolean = false): List<LabelPrintField> {
        val config = row["labelConfig"] as? Map<*, *>
        val configured = config?.get("fields") as? List<*>
        val fields = configured.orEmpty().mapNotNull { item ->
            val field = item as? Map<*, *> ?: return@mapNotNull null
            val key = safe(field["key"]).lowercase(Locale.US)
            if (key.isBlank()) return@mapNotNull null
            val value = fieldValue(row, key)
            if (value.isBlank()) return@mapNotNull null
            val label = safe(field["label"]).ifBlank { key.replace('_', ' ').replaceFirstChar { it.uppercase() } }
            LabelPrintField(
                key,
                safe(field["elementType"]).lowercase(Locale.US).ifBlank { if (key == "id") "barcode" else "text" },
                label.take(50),
                value.take(120),
                field["fontSize"]?.toString()?.toDoubleOrNull(),
                field["bold"] == true,
                safe(field["alignment"]).lowercase(Locale.US),
                field["x"]?.toString()?.toIntOrNull(),
                field["y"]?.toString()?.toIntOrNull(),
                field["width"]?.toString()?.toIntOrNull()
            )
        }
        if (fields.isNotEmpty()) return fields
        if (configuredOnly) return emptyList()
        return listOf(
            LabelPrintField("material", "text", "Material", safe(row["material"]), null, false, "", null, null, null),
            LabelPrintField("variant", "text", "Variant", safe(row["variant"]), null, false, "", null, null, null),
            LabelPrintField("gross", "text", "Gross", "${safe(row["gross"])} kg", null, false, "", null, null, null),
            LabelPrintField("net", "text", "Net", "${safe(row["net"])} kg", null, true, "", null, null, null)
        )
    }

    private fun fieldValue(row: Map<*, *>, key: String): String {
        val normalizedKey = key
            .replace(Regex("([a-z0-9])([A-Z])")) {
                "${it.groupValues[1]}_${it.groupValues[2]}"
            }
            .lowercase(Locale.US)
            .replace(Regex("[^a-z0-9]+"), "_")
            .trim('_')
        val directValue = safe(row[normalizedKey])
        if (directValue.isNotBlank()) return directValue
        val normalized = when {
            normalizedKey in listOf("barcode", "barcode_string", "barcode_value", "coil_id") -> "id"
            normalizedKey in listOf("serial_no", "serial_number", "sr_no") -> "serial_number"
            normalizedKey in listOf("mother_coil_id", "parent_coil_id", "source_coil_id") -> "invoice"
            normalizedKey == "production_line" -> "production_line_code"
            normalizedKey in listOf("batch", "batch_no", "batch_number") -> "receipt"
            normalizedKey in listOf("date", "current_date") -> "created_date"
            normalizedKey == "net" ||
                normalizedKey.contains("net_weight") ||
                normalizedKey.contains("net_weigh") ||
                normalizedKey in listOf("actual_weight", "finished_weight", "final_weight", "weight", "quantity") -> "net"
            normalizedKey == "gross" || normalizedKey.contains("gross_weight") -> "gross"
            normalizedKey == "tare" || normalizedKey.contains("tare_weight") -> "tare"
            normalizedKey in listOf("product", "product_name", "material_name", "raw_material", "raw_material_name") -> "material"
            normalizedKey in listOf("material_variant", "raw_material_variant", "variant_name") -> "variant"
            normalizedKey in listOf("parameter", "product_parameter", "baby_product_parameter") -> "variant"
            else -> normalizedKey
        }
        val value = when (normalized) {
            "serial_number" -> coilSerial(row)
            "production_line_code" -> safe(row["productionLineCode"])
            "created_date" -> safe(row["createdAt"]).take(10)
            else -> safe(row[normalized])
        }
        return if (normalized in listOf("gross", "tare", "net") && value.isNotBlank()) "$value kg" else value
    }

    private fun coilSerial(row: Map<*, *>): String {
        val id = safe(row["id"])
        val line = safe(row["productionLineCode"])
        val prefixLength = line.length + 2 + 6
        return if (line.isNotBlank() && id.length > prefixLength && id.startsWith(line)) {
            id.substring(prefixLength)
        } else id
    }

    private fun labelFormatName(row: Map<*, *>): String {
        val config = row["labelConfig"] as? Map<*, *>
        return safe(config?.get("name")).ifBlank { "COIL LABEL" }
    }

    private fun labelAlignment(row: Map<*, *>): String {
        val config = row["labelConfig"] as? Map<*, *>
        return safe(config?.get("alignment")).lowercase(Locale.US).let {
            if (it in listOf("center", "right")) it else "left"
        }
    }

    private fun textX(text: String, alignment: String, charWidth: Int): Int {
        val width = text.length * charWidth
        return when (alignment) {
            "center" -> maxOf(35, (600 - width) / 2)
            "right" -> maxOf(35, 560 - width)
            else -> 45
        }
    }

    private fun safe(value: Any?): String = (value?.toString() ?: "").replace('"', '\'').replace("\n", " ").replace("\r", " ")
    private fun detectPrinterLanguage(name: String): String {
        val lower = name.lowercase(Locale.US)
        return if (listOf("pos", "receipt", "esc", "rpp", "mtp", "58", "80mm").any { lower.contains(it) }) "ESC_POS" else "TSPL"
    }

    private fun status(): Map<String, Any> = mapOf(
        "scaleConnected" to (scaleSocket?.isConnected == true), "printerConnected" to (printerSocket?.isConnected == true),
        "scannerConnected" to (scannerSocket?.isConnected == true),
        "scaleName" to savedName("scale"), "printerName" to savedName("printer"), "scannerName" to savedName("scanner"), "liveWeight" to liveWeight,
        "printerLanguage" to (prefs.getString("printer_language", "AUTO") ?: "AUTO")
    )

    private fun savedName(role: String): String {
        val address = prefs.getString("${role}_address", "") ?: return ""
        if (address.isBlank() || !hasBluetoothPermission()) return address
        return try { adapter?.getRemoteDevice(address)?.name ?: address } catch (_: Exception) { address }
    }

    private fun emit(role: String, connected: Boolean, device: String, weight: Double?) {
        val event = mutableMapOf<String, Any>("role" to role, "connected" to connected, "device" to device)
        if (weight != null) event["weight"] = weight
        if (role == "printer") event["language"] = prefs.getString("printer_language", "AUTO") ?: "AUTO"
        runOnUiThread { eventSink?.success(event) }
    }

    private fun hasBluetoothPermission(): Boolean = Build.VERSION.SDK_INT < 31 || checkSelfPermission(Manifest.permission.BLUETOOTH_CONNECT) == PackageManager.PERMISSION_GRANTED
    private fun close(socket: BluetoothSocket?) { try { socket?.close() } catch (_: Exception) {} }
    private fun immersive() { window.decorView.systemUiVisibility = View.SYSTEM_UI_FLAG_IMMERSIVE_STICKY or View.SYSTEM_UI_FLAG_FULLSCREEN or View.SYSTEM_UI_FLAG_HIDE_NAVIGATION or View.SYSTEM_UI_FLAG_LAYOUT_FULLSCREEN or View.SYSTEM_UI_FLAG_LAYOUT_HIDE_NAVIGATION or View.SYSTEM_UI_FLAG_LAYOUT_STABLE }

    override fun onListen(arguments: Any?, events: EventChannel.EventSink?) { eventSink = events; events?.success(status()); autoConnect() }
    override fun onCancel(arguments: Any?) { eventSink = null }
    override fun onResume() { super.onResume(); immersive(); autoConnect() }
    override fun onWindowFocusChanged(hasFocus: Boolean) { super.onWindowFocusChanged(hasFocus); if (hasFocus) immersive() }
    override fun onDestroy() { try { unregisterReceiver(receiver) } catch (_: Exception) {}; close(scaleSocket); close(printerSocket); close(scannerSocket); executor.shutdownNow(); super.onDestroy() }
}
