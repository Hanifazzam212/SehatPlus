const db = db.getSiblingDB("SehatPlus");

for (const col of ["users", "doctors", "registrations"]) {
  if (!db.getCollectionNames().includes(col)) {
    db.createCollection(col);
  }
}

db.users.createIndex({ nik_or_rm: 1 }, { unique: true });
db.registrations.createIndex({ doctor_id: 1, visit_date: 1, queue_number: 1 });

db.users.updateOne(
  { nik_or_rm: "ADMIN001" },
  {
    $setOnInsert: {
      nik_or_rm: "ADMIN001",
      name: "Petugas Klinik Sehat Plus",
      password_hash: "$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi",
      role: "admin",
      deleted_at: null,
      created_at: new Date()
    }
  },
  { upsert: true }
);
