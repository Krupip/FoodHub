-- Jalankan pada database FoodHub yang sudah ada; tidak menghapus data resep.
-- Resep hanya dikelola admin dan user tidak bisa mengunggah resep,
-- jadi relasi recipes -> users (created_by) dihapus.
ALTER TABLE `recipes`
  DROP FOREIGN KEY `fk_recipes_creator`,
  DROP COLUMN `created_by`;
