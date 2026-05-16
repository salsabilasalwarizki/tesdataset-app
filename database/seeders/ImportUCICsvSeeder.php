<?php

namespace Database\Seeders;

use App\Models\{Dataset, Creator, Keyword, License, Task, SubjectArea, Doi};
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Carbon\Carbon;

class ImportUCICsvSeeder extends Seeder
{
    public function run()
    {
        $tablePath = database_path('seeders/data/UCI_table.csv');
        $databasePath = database_path('seeders/data/UCI_database.csv');
        
        if (!file_exists($tablePath) || !file_exists($databasePath)) {
            $this->command->error("❌ File CSV tidak ditemukan!");
            return;
        }

        $this->command->info("📂 Membaca file CSV...");
        
        // Baca UCI database.csv untuk mapping abstract & DOI
        $dbData = $this->readCSV($databasePath);
        $dbIndexed = collect($dbData)->keyBy(function($row) {
            return strtolower(trim($row['Name'] ?? $row['name'] ?? ''));
        });
        
        // Baca UCI table.csv
        $tableData = $this->readCSV($tablePath);
        
        $count = 0;
        $skipped = 0;
        $licenses = [];
        $tasks = [];
        $subjectAreas = [];

        // Default License
        $defaultLicense = License::firstOrCreate(
            ['license_name' => 'CC BY 4.0'],
            ['description' => 'Creative Commons Attribution 4.0 International']
        );
        $licenses['CC BY 4.0'] = $defaultLicense->license_id;

        DB::transaction(function() use ($tableData, $dbIndexed, &$count, &$skipped, &$licenses, &$tasks, &$subjectAreas) {
            
            foreach ($tableData as $index => $row) {
                try {
                    // 1. Ambil Name
                    $name = trim($row['Name'] ?? $row['name'] ?? '');
                    if (empty($name) || strlen($name) < 3) {
                        $skipped++;
                        continue;
                    }

                    // 2. Cari data tambahan dari database.csv
                    $dbRow = $dbIndexed->get(strtolower($name), []);
                    $description = trim($dbRow['Abstract'] ?? $dbRow['abstract'] ?? $row['Name'] ?? '');
                    $doiRaw = trim($dbRow['Identifier string'] ?? $dbRow['doi'] ?? '');
                    $sourceUrl = trim($dbRow['Datapage URL'] ?? $dbRow['url'] ?? '');

                    // 3. Parse characteristics & task
                    $characteristics = trim($row['Dataset Characteristics'] ?? $row['characteristics'] ?? '');
                    $taskRaw = trim($row['Associated Tasks'] ?? $row['task'] ?? $row['Default Task'] ?? '');
                    $subjectAreaRaw = trim($row['Subject Area'] ?? $row['subject_area'] ?? '');
                    $featureType = trim($row['Attribute Types'] ?? $row['feature_type'] ?? '');

                    // 4. Parse numeric
                    $numInstances = $this->parseNumber($row['# Instances'] ?? $row['Number of Instances'] ?? '0');
                    $numFeatures = $this->parseNumber($row['# Features'] ?? $row['Number of Attributes'] ?? '0');
                    $year = !empty($row['Year']) ? (int)$row['Year'] : null;

                    // 5. Handle DOI
                    $doiId = null;
                    if (!empty($doiRaw) && preg_match('/(10\.\d+\/[^\s,]+)/', $doiRaw, $matches)) {
                        $doiString = $matches[1];
                        $doi = Doi::firstOrCreate(
                            ['doi_string' => $doiString],
                            ['resolution_url' => "https://doi.org/{$doiString}"]
                        );
                        $doiId = $doi->doi_id;
                    }

                    // 6. Handle Task
                    $taskId = null;
                    if (!empty($taskRaw) && strtolower($taskRaw) !== 'other/unknown') {
                        $taskName = trim(explode(',', $taskRaw)[0]);
                        if (!isset($tasks[$taskName])) {
                            $task = Task::firstOrCreate(
                                ['task_name' => $taskName],
                                ['description' => null]
                            );
                            $tasks[$taskName] = $task->task_id;
                        }
                        $taskId = $tasks[$taskName];
                    }

                    // 7. Handle Subject Area
                    $subjectAreaId = null;
                    if (!empty($subjectAreaRaw)) {
                        if (!isset($subjectAreas[$subjectAreaRaw])) {
                            $area = SubjectArea::firstOrCreate(
                                ['area_name' => $subjectAreaRaw],
                                ['description' => null]
                            );
                            $subjectAreas[$subjectAreaRaw] = $area->area_id;
                        }
                        $subjectAreaId = $subjectAreas[$subjectAreaRaw];
                    }

                    // 8. Prepare additional_info
                    $additionalInfo = json_encode([
                        'source_url' => $sourceUrl,
                        'identifier' => $doiRaw,
                    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

                    // 9. Create Dataset
                    $dataset = Dataset::create([
                        'name' => $name,
                        'description' => Str::limit($description, 5000),
                        'donated_date' => $year ? Carbon::createFromFormat('Y', $year)->startOfYear() : null,
                        'last_updated' => now(),
                        'characteristics' => $characteristics,
                        'feature_type' => $featureType,
                        'num_instances' => $numInstances,
                        'num_features' => $numFeatures,
                        'has_missing_values' => false,
                        'additional_info' => $additionalInfo,
                        'attribute_info' => null,
                        'view_count' => 0,
                        'download_count' => 0,
                        'citation_count' => 0,
                        'task_id' => $taskId,
                        'subject_area_id' => $subjectAreaId,
                        'license_id' => $licenses['CC BY 4.0'],
                        'doi_id' => $doiId,
                        'status' => 'approved',
                        'is_public' => true,
                    ]);

                    // 10. Sync Keywords dari characteristics
                    $this->syncKeywords($dataset, $characteristics);

                    $count++;
                    if ($count % 50 === 0) {
                        $this->command->info("✅ Imported {$count} datasets...");
                    }

                } catch (\Exception $e) {
                    $skipped++;
                    $name = $row['Name'] ?? 'Unknown';
                    $this->command->warn("⚠️ Row " . ($index + 1) . " ({$name}) skipped: " . $e->getMessage());
                }
            }
        });

        $this->command->info("🎉 Import selesai!");
        $this->command->info("✅ Berhasil: {$count} dataset");
        $this->command->info("⚠️ Dilewati: {$skipped} baris");
        $this->command->info("📊 Tasks: " . count($tasks));
        $this->command->info("📊 Subject Areas: " . count($subjectAreas));
    }

    private function parseNumber($value)
    {
        if (empty($value) || $value === '-' || $value === 'null') return null;
        
        $value = strtoupper(trim($value));
        $value = preg_replace('/[^0-9.KMB]/', '', $value);
        
        if (preg_match('/^([\d.]+)\s*([KMB])?$/', $value, $matches)) {
            $num = (float) $matches[1];
            return match($matches[2] ?? null) {
                'K' => (int) ($num * 1000),
                'M' => (int) ($num * 1000000),
                'B' => (int) ($num * 1000000000),
                default => (int) $num,
            };
        }
        
        return filter_var($value, FILTER_SANITIZE_NUMBER_INT) ?: null;
    }

    private function syncKeywords(Dataset $dataset, $raw)
    {
        if (empty($raw)) return;
        
        $keywords = preg_split('/[,;]/', $raw);
        
        foreach ($keywords as $k) {
            $k = trim(strtolower($k));
            if (strlen($k) < 2 || strlen($k) > 50) continue;
            if (preg_match('/(Dataset|File|\.csv|\.txt|http)/i', $k)) continue;
            
            $keyword = Keyword::firstOrCreate(
                ['keyword_name' => $k],
                []
            );
            
            $dataset->keywords()->syncWithoutDetaching($keyword->keyword_id);
        }
    }

    private function readCSV($filePath)
    {
        $data = [];
        if (($handle = fopen($filePath, 'r')) !== false) {
            $headers = fgetcsv($handle);
            $headers = array_map(function($h) {
                return strtolower(trim($h));
            }, $headers);
            
            while (($row = fgetcsv($handle)) !== false) {
                if (count($headers) === count($row)) {
                    $data[] = array_combine($headers, $row);
                }
            }
            fclose($handle);
        }
        return $data;
    }
}