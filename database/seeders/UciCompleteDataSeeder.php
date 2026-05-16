<?php

namespace Database\Seeders;

use App\Models\{Dataset, Task, SubjectArea, License, Creator, Keyword, Doi};
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Carbon\Carbon;

class UciCompleteDataSeeder extends Seeder
{
    public function run()
    {
        $filePath = database_path('seeders/data/uci_complete.csv');
        
        if (!file_exists($filePath)) {
            $this->command->error("❌ File CSV tidak ditemukan!");
            return;
        }

        $this->command->info("📂 Membaca file CSV...");
        $data = $this->readCSV($filePath);
        
        $count = 0;
        $skipped = 0;
        $tasks = [];
        $subjectAreas = [];

        // Get or create default license
        $defaultLicense = License::firstOrCreate(
            ['license_name' => 'CC BY 4.0'],
            ['description' => 'Creative Commons Attribution 4.0 International']
        );

        DB::transaction(function() use ($data, $defaultLicense, &$count, &$skipped, &$tasks, &$subjectAreas) {
            foreach ($data as $index => $row) {
                try {
                    $this->importDataset($row, $defaultLicense, $tasks, $subjectAreas);
                    $count++;
                    
                    if ($count % 50 === 0) {
                        $this->command->info("✅ Berhasil import {$count} dataset...");
                    }
                } catch (\Exception $e) {
                    $skipped++;
                    $name = $row['name'] ?? 'Unknown';
                    $this->command->warn("⚠️ Baris " . ($index + 1) . " ({$name}) dilewati: " . $e->getMessage());
                }
            }
        });

        $this->command->info("🎉 Import selesai!");
        $this->command->info("✅ Berhasil: {$count} dataset");
        $this->command->info("⚠️ Dilewati: {$skipped} baris");
    }

    private function importDataset(array $row, $defaultLicense, &$tasks, &$subjectAreas)
    {
        $name = trim($row['name'] ?? '');
        if (empty($name)) throw new \Exception("Nama dataset kosong.");

        $description = trim($row['description'] ?? $name);
        
        $donatedDate = null;
        if (!empty($row['donated_date'])) {
            try {
                $donatedDate = Carbon::parse($row['donated_date'])->startOfDay();
            } catch (\Exception $e) { $donatedDate = null; }
        }

        $numInstances = $this->parseNumericValue($row['num_instances'] ?? null);
        $numFeatures = $this->parseNumericValue($row['num_features'] ?? null);

        // Handle Task
        $taskId = null;
        $taskName = trim($row['task'] ?? '');
        if (!empty($taskName) && $taskName !== 'null') {
            if (!isset($tasks[$taskName])) {
                $task = Task::firstOrCreate(['task_name' => $taskName]);
                $tasks[$taskName] = $task->task_id;
            }
            $taskId = $tasks[$taskName];
        }

        // Handle Subject Area
        $subjectAreaId = null;
        $subjectName = trim($row['subject_area'] ?? 'Computer Science');
        if (!empty($subjectName) && $subjectName !== 'null') {
            if (!isset($subjectAreas[$subjectName])) {
                $subjectArea = SubjectArea::firstOrCreate(['area_name' => $subjectName]);
                $subjectAreas[$subjectName] = $subjectArea->area_id;
            }
            $subjectAreaId = $subjectAreas[$subjectName];
        }

        // Handle DOI
        $doiId = null;
        $doiString = trim($row['doi'] ?? '');
        if (!empty($doiString) && Str::startsWith($doiString, '10.')) {
            $doi = Doi::firstOrCreate(
                ['doi_string' => $doiString],
                ['resolution_url' => "https://doi.org/{$doiString}"]
            );
            $doiId = $doi->doi_id;
        }

        $additionalInfo = json_encode([
            'source_url' => $row['url'] ?? null,
            'download_url' => $row['download_url'] ?? null,
            'identifier' => $row['identifier'] ?? null,
        ]);

        $dataset = Dataset::create([
            'name' => $name,
            'description' => Str::limit($description, 5000),
            'donated_date' => $donatedDate,
            'last_updated' => now(),
            'characteristics' => trim($row['characteristics'] ?? ''),
            'feature_type' => trim($row['feature_type'] ?? ''),
            'num_instances' => $numInstances,
            'num_features' => $numFeatures,
            'has_missing_values' => filter_var($row['has_missing_values'] ?? false, FILTER_VALIDATE_BOOLEAN),
            'additional_info' => $additionalInfo,
            'attribute_info' => null,
            'view_count' => 0,
            'download_count' => 0,
            'citation_count' => 0,
            'task_id' => $taskId,
            'subject_area_id' => $subjectAreaId,
            'license_id' => $defaultLicense->license_id,
            'doi_id' => $doiId,
            'status' => 'approved',
            'is_public' => true,
        ]);

        // Sync creators
        $this->syncCreators($dataset, $row['creators'] ?? '');

        // Sync keywords dari characteristics
        $this->syncKeywords($dataset, $row['characteristics'] ?? '');
    }

    private function syncCreators(Dataset $dataset, string $creatorsRaw): void
    {
        if (empty($creatorsRaw) || $creatorsRaw === 'null') return;
        
        $names = array_filter(array_map('trim', explode(';', $creatorsRaw)));
        
        foreach ($names as $creatorName) {
            if (empty($creatorName) || strlen($creatorName) > 100) continue;
            
            $creator = Creator::firstOrCreate(
                ['name' => Str::limit($creatorName, 100)],
                ['email' => null, 'affiliation' => null]
            );
            
            $dataset->creators()->syncWithoutDetaching([
                $creator->creator_id => ['contribution_role' => 'author']
            ]);
        }
    }

    private function syncKeywords(Dataset $dataset, string $characteristics): void
    {
        if (empty($characteristics) || $characteristics === 'null') return;
        
        $keywords = array_filter(array_map('trim', explode(',', $characteristics)));
        
        foreach ($keywords as $kw) {
            if (empty($kw) || strlen($kw) < 2 || strlen($kw) > 50) continue;
            
            $keyword = Keyword::firstOrCreate(
                ['keyword_name' => Str::lower($kw)],
                []
            );
            
            $dataset->keywords()->syncWithoutDetaching($keyword->keyword_id);
        }
    }

    private function parseNumericValue($value): ?int
    {
        if (empty($value) || $value === '-' || $value === 'null') return null;
        $value = strtoupper(trim($value));
        $value = preg_replace('/[^0-9.KMB]/', '', $value);
        
        if (preg_match('/^([\d.]+)\s*([KMB])?$/', $value, $matches)) {
            $num = (float) $matches[1];
            $suffix = $matches[2] ?? null;
            return match($suffix) {
                'K' => (int) ($num * 1000),
                'M' => (int) ($num * 1000000),
                'B' => (int) ($num * 1000000000),
                default => (int) $num,
            };
        }
        return (int) filter_var($value, FILTER_SANITIZE_NUMBER_INT) ?: null;
    }

    private function readCSV($filePath)
    {
        $data = [];
        if (($handle = fopen($filePath, 'r')) !== false) {
            $headers = fgetcsv($handle);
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