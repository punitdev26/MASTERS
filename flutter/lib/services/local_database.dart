import 'package:path/path.dart' as p;
import 'package:sqflite/sqflite.dart';

import '../models.dart';

class LocalDatabase {
  Database? _database;

  Future<Database> get database async {
    if (_database != null) return _database!;
    final path = p.join(await getDatabasesPath(), 'master_india.db');
    _database = await openDatabase(
      path,
      version: 3,
      onCreate: (db, _) => db.execute('''
        CREATE TABLE records(
          id TEXT PRIMARY KEY,
          receipt TEXT UNIQUE NOT NULL,
          invoice TEXT NOT NULL,
          material TEXT NOT NULL,
          variant TEXT NOT NULL,
          gross REAL NOT NULL,
          tare REAL NOT NULL,
          net REAL NOT NULL,
          type TEXT NOT NULL,
          truck TEXT,
          customer TEXT,
          operator TEXT,
          printStatus TEXT NOT NULL,
          createdAt TEXT NOT NULL,
          driverName TEXT,
          driverPhone TEXT,
          partyName TEXT,
          weighbridge TEXT,
          entryWeight REAL,
          exitWeight REAL,
          entryAt TEXT,
          exitAt TEXT,
          status TEXT,
          remarks TEXT,
          sourceReceipt TEXT,
          productionLineId INTEGER,
          productionLineCode TEXT,
          isTest INTEGER NOT NULL DEFAULT 0,
          synced INTEGER NOT NULL DEFAULT 0
        )
      '''),
      onUpgrade: (db, oldVersion, _) async {
        if (oldVersion < 2) {
          for (final column in const [
            'driverName TEXT',
            'driverPhone TEXT',
            'partyName TEXT',
            'weighbridge TEXT',
            'entryWeight REAL',
            'exitWeight REAL',
            'entryAt TEXT',
            'exitAt TEXT',
            'status TEXT',
            'remarks TEXT',
            'sourceReceipt TEXT',
          ]) {
            await db.execute('ALTER TABLE records ADD COLUMN $column');
          }
        }
        if (oldVersion < 3) {
          for (final column in const [
            'productionLineId INTEGER',
            'productionLineCode TEXT',
            'isTest INTEGER NOT NULL DEFAULT 0',
          ]) {
            await db.execute('ALTER TABLE records ADD COLUMN $column');
          }
        }
      },
    );
    return _database!;
  }

  Future<List<WeightRecord>> records() async {
    final db = await database;
    final rows = await db.query(
      'records',
      orderBy: 'createdAt DESC',
      limit: 500,
    );
    return rows.map(WeightRecord.fromJson).toList();
  }

  Future<void> upsert(WeightRecord record, {required bool synced}) async {
    final db = await database;
    await db.insert('records', {
      ...record.toJson(),
      'synced': synced ? 1 : 0,
    }, conflictAlgorithm: ConflictAlgorithm.replace);
  }
}
