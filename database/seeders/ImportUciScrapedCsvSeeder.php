<?php

namespace Database\Seeders;

use App\Models\{Dataset, Creator, Keyword, License, Task, SubjectArea, Doi};
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Carbon\Carbon;

class ImportUciScrapedCsvSeeder extends Seeder
{
    public function run()
    {
        // Pastikan file CSV sudah dipindahkan ke folder ini dengan nama uci_scrape_final.csv
        $filePath = database_path('seeders/data/uci_scrape_final.csv');
        
        if (!file_exists($filePath)) {
            $this->command->error("❌ File tidak ditemukan: {$filePath}");
            return;
        }

        $this->command->info("📂 Membaca file: uci_scrape_final.csv ...");
        $data = $this->readCSV($filePath);
        
        if (empty($data)) {
            $this->command->error("❌ CSV kosong atau format salah.");
            return;
        }

        $count = 0;
        $skipped = 0;
        
        // Cache untuk relasi agar query lebih cepat saat import ribuan data
        $licenses = [];
        $tasks = [];
        $subjectAreas = [];

        // Default License
        $licenses['CC BY 4.0'] = License::firstOrCreate(
            ['license_name' => 'CC BY 4.0'],
            ['description' => 'Creative Commons Attribution 4.0 International']
        )->license_id;

        // Menggunakan Transaction untuk keamanan data dan performa
        DB::transaction(function() use ($data, &$count, &$skipped, &$licenses, &$tasks, &$subjectAreas) {
            
            foreach ($data as $index => $row) {
                try {
                    // 1. Ambil Name (Cek beberapa kemungkinan nama kolom)
                    $name = Dataset::getCsvValue($row, ['name', 'title', 'item_page_title', 'dataset_name'], '');
                    
                    if (empty($name) || strlen($name) < 3) {
                        $skipped++;
                        continue; // Skip baris kosong
                    }

                    // 2. Ambil Description / Abstract
                    $description = Dataset::getCsvValue($row, ['dataset_details', 'abstract', 'Additional_Information', 'data2'], '');
                    $description = strip_tags(html_entity_decode($description)); // Bersihkan HTML

                    // 3. Parse Date
                    $donatedDate = null;
                    $dateStr = Dataset::getCsvValue($row, ['Donation_Date', 'Donated on', 'donated_date'], null);
                    if ($dateStr) {
                        try {
                            // Coba parse tanggal (format M/D/YYYY atau YYYY-MM-DD)
                            // Hapus kata "Donated on" jika ada
                            $cleanDate = str_replace('Donated on', '', $dateStr);
                            $donatedDate = Carbon::parse(trim($cleanDate))->format('Y-m-d');
                        } catch (\Exception $e) {
                            // Abaikan jika tanggal tidak valid
                        }
                    }

                    // 4. Parse Numeric (Citations, Views, Instances)
                    $viewCount = Dataset::parseCsvNumber(Dataset::getCsvValue($row, ['views', 'views_count', '# Views'], 0));
                    $citationCount = Dataset::parseCsvNumber(Dataset::getCsvValue($row, ['citations', 'citation_count', '# Citations'], 0));
                    $numInstances = Dataset::parseCsvNumber(Dataset::getCsvValue($row, ['num_instances', 'number_of_instances', '# Instances'], null));
                    $numFeatures = Dataset::parseCsvNumber(Dataset::getCsvValue($row, ['num_features', 'number_of_features', '# Features'], null));

                    // 5. Handle DOI
                    $doiId = null;
                    $doiRaw = Dataset::getCsvValue($row, ['doi', 'DOI', 'Dataset_DOI'], '');
                    if (preg_match('/(10\.\d+\/[^\s,]+)/', $doiRaw, $matches)) {
                        $doiString = $matches[1];
                        $doi = Doi::firstOrCreate(
                            ['doi_string' => $doiString],
                            ['resolution_url' => "https://doi.org/{$doiString}"]
                        );
                        $doiId = $doi->doi_id;
                    }

                    // 6. Handle License
                    $licenseRaw = Dataset::getCsvValue($row, ['license', 'License', 'detail_license'], '');
                    $licenseId = $licenses['CC BY 4.0']; // Default
                    if (stripos($licenseRaw, 'creative commons') !== false) {
                        if (!isset($licenses['CC'])) {
                            $lic = License::firstOrCreate(['license_name' => 'CC BY 4.0']);
                            $licenses['CC'] = $lic->license_id;
                        }
                        $licenseId = $licenses['CC'];
                    }

                    // 7. Handle Task & Subject Area
                    $taskId = $this->getOrCreateTask(Dataset::getCsvValue($row, ['associated_tasks', 'task', 'task_name'], ''), $tasks);
                    $subjectAreaId = $this->getOrCreateSubjectArea(Dataset::getCsvValue($row, ['subject_area', 'area', 'subject area'], 'Other'), $subjectAreas);

                    // 8. Prepare additional_info
                    $additionalInfo = json_encode([
                        'source_url' => Dataset::getCsvValue($row, ['url', 'item_page_link', 'datapage_url'], null),
                        'download_size' => Dataset::getCsvValue($row, ['download_size', 'file_size'], null),
                        'thumbnail_url' => Dataset::getCsvValue($row, ['image_url', 'image', 'thumbnail'], null),
                    ]);

                    // 9. Create Dataset
                    $dataset = Dataset::create([
                        'name' => $name,
                        'description' => Str::limit($description, 5000),
                        'donated_date' => $donatedDate,
                        'last_updated' => now(),
                        'characteristics' => Dataset::getCsvValue($row, ['characteristics', 'dataset_characteristics', 'data_types'], ''),
                        'feature_type' => Dataset::getCsvValue($row, ['feature_type', 'data_type'], ''),
                        'num_instances' => $numInstances,
                        'num_features' => $numFeatures,
                        'has_missing_values' => stripos(Dataset::getCsvValue($row, ['has_missing_values', 'missing_values'], ''), 'yes') !== false,
                        'additional_info' => $additionalInfo,
                        'attribute_info' => null,
                        'view_count' => $viewCount,
                        'download_count' => 0,
                        'citation_count' => $citationCount,
                        'task_id' => $taskId,
                        'subject_area_id' => $subjectAreaId,
                        'license_id' => $licenseId,
                        'doi_id' => $doiId,
                        'status' => 'approved',
                        'is_public' => true,
                    ]);

                    // 10. Sync Creators
                    $this->syncCreators($dataset, Dataset::getCsvValue($row, ['creators', 'author', 'creator_names'], ''));
                    
                    // 11. Sync Keywords (dari characteristics)
                    $this->syncKeywords($dataset, Dataset::getCsvValue($row, ['characteristics', 'dataset_characteristics'], ''));

                    $count++;
                    if ($count % 50 === 0) $this->command->info("✅ Imported {$count} datasets...");

                } catch (\Exception $e) {
                    $skipped++;
                    $this->command->warn("⚠️ Error row " . ($index + 1) . ": " . $e->getMessage());
                }
            }
        });

        $this->command->info("🎉 Selesai!");
        $this->command->info("✅ Masuk: {$count}");
        $this->command->info("⚠️ Dilewati: {$skipped}");
    }

    private function getOrCreateTask($raw, &$cache)
    {
        if (empty($raw)) return null;
        $name = trim(explode(',', $raw)[0]);
        if (!isset($cache[$name])) {
            $task = Task::firstOrCreate(['task_name' => $name]);
            $cache[$name] = $task->task_id;
        }
        return $cache[$name];
    }

    private function getOrCreateSubjectArea($raw, &$cache)
    {
        if (empty($raw)) return null;
        $name = trim($raw);
        if (!isset($cache[$name])) {
            $area = SubjectArea::firstOrCreate(['area_name' => $name]);
            $cache[$name] = $area->area_id;
        }
        return $cache[$name];
    }

    private function syncCreators(Dataset $dataset, $raw)
    {
        if (empty($raw)) return;
        // Pisahkan kreator berdasarkan koma atau titik koma
        $names = preg_split('/[,;]/', $raw);
        foreach ($names as $n) {
            $n = trim($n);
            if (strlen($n) > 3 && strlen($n) < 100) {
                $creator = Creator::firstOrCreate(['name' => $n], ['email' => null, 'affiliation' => null]);
                $dataset->creators()->syncWithoutDetaching([$creator->creator_id => ['contribution_role' => 'author']]);
            }
        }
    }

    private function syncKeywords(Dataset $dataset, $raw)
    {
        if (empty($raw)) return;
        $keywords = preg_split('/[,;]/', $raw);
        foreach ($keywords as $k) {
            $k = trim(strtolower($k));
            if (strlen($k) > 2 && strlen($k) < 50) {
                $keyword = Keyword::firstOrCreate(['keyword_name' => $k], []);
                $dataset->keywords()->syncWithoutDetaching($keyword->keyword_id);
            }
        }
    }

    private function readCSV($filePath)
    {
        $data = [];
        if (($handle = fopen($filePath, 'r')) !== false) {
            $headers = fgetcsv($handle);
            // Normalisasi header ke lowercase agar mudah dicari
            $headers = array_map('strtolower', $headers); 
            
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