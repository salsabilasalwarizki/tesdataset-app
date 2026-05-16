<?php

namespace App\Http\Controllers;

use App\Models\{Dataset, Creator, Variable, File, Task, SubjectArea, License, Doi, Keyword, Paper};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class ContributeController extends Controller
{
    /*
    |--------------------------------------------------------------------------
    | PUBLIC ROUTES
    |--------------------------------------------------------------------------
    */

    /**
     * Donation Policy Page (Gate before form)
     */
    public function policy()
    {
        return view('contribute.policy');
    }

    /*
    |--------------------------------------------------------------------------
    | PAGE 1/7: METADATA
    |--------------------------------------------------------------------------
    */

    public function createMetadata()
    {
        $tasks = Task::all();
        $subjectAreas = SubjectArea::all();
        $oldData = Session::get('contribute_data', []);
        
        return view('contribute.metadata', compact('tasks', 'subjectAreas', 'oldData'));
    }

    public function storeMetadata(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'abstract' => 'required|string|max:1000',
            'num_instances' => 'required|integer|min:0',
            'num_features' => 'nullable|integer|min:0',
            'doi' => 'nullable|string|max:255',
            'characteristics' => 'required|array|min:1',
            'characteristics.*' => 'string|in:Tabular,Sequential,Multivariate,Time-Series,Text,Image,Spatiotemporal,Other',
            'subject_area' => 'required|string',
            'associated_tasks' => 'required|array|min:1',
            'associated_tasks.*' => 'string|in:Classification,Regression,Clustering,Other',
            'feature_types' => 'nullable|array',
            'feature_types.*' => 'string|in:Real,Categorical,Integer',
        ]);

        Session::put('contribute_data', [
            'name' => $validated['name'],
            'description' => $validated['abstract'],
            'num_instances' => $validated['num_instances'],
            'num_features' => $validated['num_features'] ?? null,
            'doi' => $validated['doi'] ?? null,
            'characteristics' => $validated['characteristics'],
            'subject_area' => $validated['subject_area'],
            'associated_tasks' => $validated['associated_tasks'],
            'feature_types' => $validated['feature_types'] ?? [],
            // Initialize empty arrays for later pages
            'paper' => [],
            'creators' => [],
            'files' => [],
            'keywords' => [],
            'variables' => [],
        ]);

        return redirect()->route('contribute.paper');
    }

    /*
    |--------------------------------------------------------------------------
    | PAGE 2/7: INTRODUCTORY PAPER
    |--------------------------------------------------------------------------
    */

    public function createPaper()
    {
        if (!Session::has('contribute_data')) {
            return redirect()->route('contribute.metadata')->with('error', 'Please fill metadata first.');
        }
        $oldPaper = Session::get('contribute_data.paper', []);
        return view('contribute.paper', compact('oldPaper'));
    }

    public function storePaper(Request $request)
    {
        $validated = $request->validate([
            'paper_id_type' => 'nullable|string|in:DOI,arXiv,PubMed,None',
            'paper_id' => 'nullable|string|max:255',
            'title' => 'required|string|max:500',
            'authors' => 'required|string|max:1000',
            'venue' => 'required|string|max:255',
            'year' => 'required|integer|min:1900|max:' . date('Y'),
            'url' => 'nullable|url|max:500',
        ]);

        $data = Session::get('contribute_data');
        $data['paper'] = $validated;
        Session::put('contribute_data', $data);

        return redirect()->route('contribute.creators');
    }

    /*
    |--------------------------------------------------------------------------
    | PAGE 3/7: CREATORS
    |--------------------------------------------------------------------------
    */

    public function createCreators()
    {
        if (!Session::has('contribute_data')) {
            return redirect()->route('contribute.metadata')->with('error', 'Please fill metadata first.');
        }
        $creatorsData = Session::get('contribute_data.creators', []);
        return view('contribute.creators', compact('creatorsData'));
    }

    public function storeCreators(Request $request)
    {
        $validated = $request->validate([
            'creators' => 'nullable|array',
            'creators.*.name' => 'required_with:creators|string|max:255',
            'creators.*.affiliation' => 'nullable|string|max:255',
            'creators.*.email' => 'nullable|email|max:255',
            'creators.*.orcid' => 'nullable|regex:/^\d{4}-\d{4}-\d{4}-\d{4}$/|max:20',
            'creators.*.contribution_role' => 'nullable|string|in:Creator,Donor,Analyst,Data Collector,Other',
        ]);

        $data = Session::get('contribute_data');
        $data['creators'] = $validated['creators'] ?? [];
        Session::put('contribute_data', $data);

        return redirect()->route('contribute.files');
    }

    /*
    |--------------------------------------------------------------------------
    | PAGE 4/7: FILES UPLOAD
    |--------------------------------------------------------------------------
    */

    public function createFiles()
    {
        if (!Session::has('contribute_data')) {
            return redirect()->route('contribute.metadata')->with('error', 'Please fill metadata first.');
        }
        return view('contribute.files');
    }

    public function storeFiles(Request $request)
    {
        // Note: Files are temporarily stored and processed on final submit
        // Here we only validate and store metadata in session
        
        $validated = $request->validate([
            'file_format' => 'required|in:tabular,other',
            'has_header' => 'nullable|boolean',
            'has_missing' => 'nullable|boolean',
            'tabular_file' => 'required_if:file_format,tabular|file|mimes:csv,arff,txt|max:51200',
            'other_file' => 'required_if:file_format,other|file|max:51200',
            'test_file' => 'nullable|file|max:51200',
            'graphics' => 'nullable|image|mimes:png,jpg,jpeg,gif|max:10240',
            'variables' => 'nullable|array',
            'variables.*.name' => 'nullable|string|max:255',
            'variables.*.role' => 'nullable|string|in:Feature,Target,ID',
            'variables.*.type' => 'nullable|string|in:Continuous,Categorical,Integer,Real',
        ]);

        $data = Session::get('contribute_data');
        
        // Store file metadata in session (actual files processed on final submit)
        $filesInfo = [];
        
        if ($validated['file_format'] === 'tabular' && $request->hasFile('tabular_file')) {
            $file = $request->file('tabular_file');
            $filesInfo[] = [
                'name' => $file->getClientOriginalName(),
                'size' => $file->getSize(),
                'extension' => $file->getClientOriginalExtension(),
                'mime' => $file->getMimeType(),
                'is_primary' => true,
                'has_header' => $validated['has_header'] ?? false,
                'has_missing' => $validated['has_missing'] ?? false,
            ];
        }
        
        if ($validated['file_format'] === 'other' && $request->hasFile('other_file')) {
            $file = $request->file('other_file');
            $filesInfo[] = [
                'name' => $file->getClientOriginalName(),
                'size' => $file->getSize(),
                'extension' => $file->getClientOriginalExtension(),
                'mime' => $file->getMimeType(),
                'is_primary' => true,
            ];
        }
        
        if ($request->hasFile('test_file')) {
            $file = $request->file('test_file');
            $filesInfo[] = [
                'name' => $file->getClientOriginalName(),
                'size' => $file->getSize(),
                'extension' => $file->getClientOriginalExtension(),
                'mime' => $file->getMimeType(),
                'is_primary' => false,
                'is_test_data' => true,
            ];
        }
        
        $data['files'] = $filesInfo;
        $data['file_format'] = $validated['file_format'];
        
        // Store variables if provided
        if (!empty($validated['variables'])) {
            $data['variables'] = array_filter($validated['variables'], fn($v) => !empty($v['name']));
        }
        
        // Graphics
        if ($request->hasFile('graphics')) {
            $g = $request->file('graphics');
            $data['graphics'] = [
                'name' => $g->getClientOriginalName(),
                'size' => $g->getSize(),
                'extension' => $g->getClientOriginalExtension(),
            ];
        }
        
        Session::put('contribute_data', $data);
        return redirect()->route('contribute.keywords');
    }

    /*
    |--------------------------------------------------------------------------
    | PAGE 5/7: KEYWORDS
    |--------------------------------------------------------------------------
    */

    public function createKeywords()
    {
        if (!Session::has('contribute_data')) {
            return redirect()->route('contribute.metadata')->with('error', 'Please fill metadata first.');
        }
        
        $keywordsData = Session::get('contribute_data.keywords', []);
        
        // Get all existing keywords from database for suggestions
        $allKeywords = Keyword::pluck('keyword_name')->toArray();
        
        // Add popular keywords if not in database
        $popularKeywords = [
            'Classification', 'Regression', 'Clustering', 'Machine Learning',
            'Deep Learning', 'Neural Networks', 'Data Mining', 'Pattern Recognition',
            'Natural Language Processing', 'Computer Vision', 'Time Series',
            'Image Processing', 'Text Mining', 'Supervised Learning',
            'Unsupervised Learning', 'Reinforcement Learning', 'Feature Extraction',
            'Dimensionality Reduction', 'Ensemble Methods', 'Cross Validation'
        ];
        
        $allKeywords = array_unique(array_merge($allKeywords, $popularKeywords));
        sort($allKeywords);
        
        return view('contribute.keywords', compact('keywordsData', 'allKeywords'));
    }

    public function storeKeywords(Request $request)
    {
        $validated = $request->validate([
            'keywords' => 'nullable|string|max:1000',
        ]);
        
        $keywords = [];
        if (!empty($validated['keywords'])) {
            $keywords = json_decode($validated['keywords'], true) ?? [];
            // Sanitize keywords
            $keywords = array_map(fn($k) => Str::title(trim($k)), array_filter($keywords));
        }
        
        $data = Session::get('contribute_data');
        $data['keywords'] = $keywords;
        Session::put('contribute_data', $data);
        
        return redirect()->route('contribute.variable-info');
    }

    /*
    |--------------------------------------------------------------------------
    | PAGE 6/7: VARIABLE INFORMATION
    |--------------------------------------------------------------------------
    */

    public function createVariableInfo()
    {
        if (!Session::has('contribute_data')) {
            return redirect()->route('contribute.metadata')->with('error', 'Please fill metadata first.');
        }
        
        $data = Session::get('contribute_data');
        $variables = $data['variables'] ?? [];
        
        return view('contribute.variable-info', compact('data', 'variables'));
    }

    public function storeVariableInfo(Request $request)
    {
        $validated = $request->validate([
            'class_labels' => 'nullable|string|max:5000',
            'variable_info' => 'nullable|string|max:10000',
        ]);
        
        $contributeData = Session::get('contribute_data');
        $contributeData['class_labels'] = $validated['class_labels'] ?? null;
        $contributeData['variable_info'] = $validated['variable_info'] ?? null;
        Session::put('contribute_data', $contributeData);
        
        // Redirect to Page 7: Descriptive Questions
        return redirect()->route('contribute.descriptive');
    }

    /*
    |--------------------------------------------------------------------------
    | PAGE 7/7: DESCRIPTIVE QUESTIONS & FINAL SUBMIT
    |--------------------------------------------------------------------------
    */

    public function createDescriptive()
    {
        if (!Session::has('contribute_data')) {
            return redirect()->route('contribute.metadata')->with('error', 'Please fill metadata first.');
        }
        
        $data = Session::get('contribute_data');
        return view('contribute.descriptive', compact('data'));
    }

    public function submitDonation(Request $request)
    {
        $data = Session::get('contribute_data');
        
        if (!$data) {
            return redirect()->route('contribute.policy')->with('error', 'Session expired. Please start over.');
        }
        
        // Validate descriptive questions
        $validated = $request->validate([
            'purpose' => 'required|string|max:5000',
            'funding' => 'nullable|string|max:1000',
            'instances_represent' => 'required|string|max:1000',
            'data_splits' => 'nullable|string|max:1000',
            'sensitive_data' => 'nullable|string|max:2000',
            'preprocessing' => 'nullable|string|max:5000',
            'additional_info' => 'nullable|string|max:10000',
            'citation_requests' => 'nullable|string|max:2000',
        ]);
        
        try {
            // ===== 1. CREATE DATASET =====
            $dataset = Dataset::create([
                'name' => $data['name'],
                'description' => $data['description'],
                'donated_date' => now(),
                'last_updated' => now(),
                'characteristics' => !empty($data['characteristics']) ? implode(', ', $data['characteristics']) : null,
                'feature_type' => !empty($data['feature_types']) ? implode(', ', $data['feature_types']) : null,
                'num_instances' => $data['num_instances'] ?? null,
                'num_features' => $data['num_features'] ?? null,
                'has_missing_values' => false,
                'additional_info' => json_encode([
                    'descriptive' => [
                        'purpose' => $validated['purpose'] ?? null,
                        'funding' => $validated['funding'] ?? null,
                        'instances_represent' => $validated['instances_represent'] ?? null,
                        'data_splits' => $validated['data_splits'] ?? null,
                        'sensitive_data' => $validated['sensitive_data'] ?? null,
                        'preprocessing' => $validated['preprocessing'] ?? null,
                        'citation_requests' => $validated['citation_requests'] ?? null,
                    ],
                    'variable_info' => $data['variable_info'] ?? null,
                    'class_labels' => $data['class_labels'] ?? null,
                ]),
                'task_id' => Task::where('task_name', $data['associated_tasks'][0] ?? 'Other')->first()?->task_id,
                'subject_area_id' => SubjectArea::where('area_name', $data['subject_area'])->first()?->area_id,
                'license_id' => License::where('license_name', 'CC BY 4.0')->first()?->license_id,
                'view_count' => 0,
                'download_count' => 0,
                'citation_count' => 0,
            ]);
            
            // ===== 2. LINK DOI =====
            if (!empty($data['doi'])) {
                $doi = Doi::firstOrCreate(
                    ['doi_string' => $data['doi']],
                    ['resolution_url' => "https://doi.org/{$data['doi']}"]
                );
                $dataset->update(['doi_id' => $doi->doi_id]);
            }
            
            // ===== 3. LINK PAPER =====
            if (!empty($data['paper']['title'])) {
                $paper = Paper::create([
                    'title' => $data['paper']['title'],
                    'authors' => $data['paper']['authors'],
                    'publication_year' => $data['paper']['year'],
                    'venue' => $data['paper']['venue'],
                    'paper_doi' => $data['paper']['paper_id_type'] !== 'None' ? $data['paper']['paper_id'] : null,
                    'paper_url' => $data['paper']['url'],
                ]);
                $dataset->papers()->attach($paper->paper_id);
            }
            
            // ===== 4. LINK CREATORS =====
            $user = Auth::user();
            if (!empty($data['creators'])) {
                foreach ($data['creators'] as $c) {
                    $creator = Creator::firstOrCreate(
                        ['name' => $c['name']],
                        [
                            'affiliation' => $c['affiliation'] ?? null,
                            'email' => $c['email'] ?? null,
                            'orcid' => $c['orcid'] ?? null,
                        ]
                    );
                    $dataset->creators()->attach($creator->creator_id, [
                        'contribution_role' => $c['contribution_role'] ?? 'Creator',
                    ]);
                }
            } else {
                // Auto-add current user as donor if no creators specified
                $creator = Creator::firstOrCreate(
                    ['name' => $user->name],
                    ['affiliation' => $user->institution ?? null, 'email' => $user->email]
                );
                $dataset->creators()->attach($creator->creator_id, ['contribution_role' => 'Donor']);
            }
            
            // ===== 5. LINK KEYWORDS =====
            if (!empty($data['keywords'])) {
                foreach ($data['keywords'] as $kwName) {
                    $keyword = Keyword::firstOrCreate(['keyword_name' => $kwName]);
                    $dataset->keywords()->attach($keyword->keyword_id);
                }
            }
            
            // ===== 6. UPLOAD & PROCESS FILES =====
            $uploadPath = "datasets/{$dataset->dataset_id}";
            Storage::makeDirectory($uploadPath);
            
            // Note: In production, you'd store files temporarily during the flow
            // For now, we assume files are re-uploaded on final submit or use session metadata
            // This is a simplified version - in production, use temporary storage
            
            if ($request->hasFile('data_files')) {
                foreach ($request->file('data_files') as $index => $file) {
                    $filename = $file->store($uploadPath, 'public');
                    File::create([
                        'dataset_id' => $dataset->dataset_id,
                        'filename' => basename($filename),
                        'original_filename' => $file->getClientOriginalName(),
                        'file_format' => strtoupper($file->getClientOriginalExtension()),
                        'file_size' => $this->formatFileSize($file->getSize()),
                        'file_size_bytes' => $file->getSize(),
                        'mime_type' => $file->getMimeType(),
                        'is_primary' => $index === 0,
                    ]);
                }
            } elseif (!empty($data['files'])) {
                // Fallback: use session file metadata (in production, move from temp storage)
                foreach ($data['files'] as $index => $fileMeta) {
                    // Create placeholder file record (actual file would be moved from temp storage)
                    File::create([
                        'dataset_id' => $dataset->dataset_id,
                        'filename' => Str::slug($fileMeta['name']) . '.' . $fileMeta['extension'],
                        'original_filename' => $fileMeta['name'],
                        'file_format' => strtoupper($fileMeta['extension']),
                        'file_size' => $this->formatFileSize($fileMeta['size']),
                        'file_size_bytes' => $fileMeta['size'],
                        'mime_type' => $fileMeta['mime'] ?? 'application/octet-stream',
                        'is_primary' => $fileMeta['is_primary'] ?? ($index === 0),
                    ]);
                }
            }
            
            // Graphics
            if ($request->hasFile('graphics')) {
                $g = $request->file('graphics');
                $filename = $g->store("{$uploadPath}/graphics", 'public');
                File::create([
                    'dataset_id' => $dataset->dataset_id,
                    'filename' => basename($filename),
                    'original_filename' => $g->getClientOriginalName(),
                    'file_format' => strtoupper($g->getClientOriginalExtension()),
                    'file_size' => $this->formatFileSize($g->getSize()),
                    'file_size_bytes' => $g->getSize(),
                    'mime_type' => $g->getMimeType(),
                    'is_primary' => false,
                ]);
            }
            
            // ===== 7. SAVE VARIABLES =====
            if (!empty($data['variables'])) {
                foreach ($data['variables'] as $index => $var) {
                    if (!empty($var['name'])) {
                        Variable::create([
                            'dataset_id' => $dataset->dataset_id,
                            'variable_name' => $var['name'],
                            'role' => $var['role'] ?? 'Feature',
                            'type' => $var['type'] ?? 'Continuous',
                            'description' => $var['description'] ?? null,
                            'order_index' => $index + 1,
                        ]);
                    }
                }
            } elseif (!empty($data['files'])) {
                // Auto-extract variables from first CSV if no manual variables provided
                $primaryFile = collect($data['files'])->firstWhere('is_primary', true);
                if ($primaryFile && in_array(strtolower($primaryFile['extension']), ['csv', 'txt'])) {
                    // In production: parse actual file from temp storage
                    // For now: create placeholder variables
                    $this->parseVariablesFromCSV($dataset, $primaryFile);
                }
            }
            
            // ===== 8. CLEAR SESSION =====
            Session::forget('contribute_data');
            
            // ===== 9. REDIRECT WITH SUCCESS =====
            return redirect()->route('profile.datasets')
                ->with('success', '🎉 Dataset "' . $dataset->name . '" has been successfully submitted! It will be reviewed before publication.');
                
        } catch (\Exception $e) {
            // Log error for debugging
            Log::error('Dataset submission error: ' . $e->getMessage(), [
                'user_id' => Auth::id(),
                'data_preview' => array_keys($data ?? []),
            ]);
            
            return redirect()->back()
                ->with('error', 'An error occurred while submitting: ' . $e->getMessage())
                ->withInput();
        }
    }

    /*
    |--------------------------------------------------------------------------
    | HELPER METHODS
    |--------------------------------------------------------------------------
    */
    
    private function formatFileSize(int $bytes): string
    {
        if ($bytes === 0) return '0 Bytes';
        $units = ['B', 'KB', 'MB', 'GB'];
        $k = 1024;
        $i = floor(log($bytes, $k));
        return round($bytes / pow($k, $i), 2) . ' ' . $units[$i];
    }

    private function parseVariablesFromCSV(Dataset $dataset, array $fileMeta): void
    {
        // In production: parse actual CSV file from temporary storage
        // This is a placeholder that creates sample variables
        
        $sampleVariables = [
            ['name' => 'column_1', 'type' => 'Continuous', 'role' => 'Feature'],
            ['name' => 'column_2', 'type' => 'Continuous', 'role' => 'Feature'],
            ['name' => 'target', 'type' => 'Categorical', 'role' => 'Target'],
        ];
        
        foreach ($sampleVariables as $index => $var) {
            Variable::create([
                'dataset_id' => $dataset->dataset_id,
                'variable_name' => $var['name'],
                'role' => $var['role'],
                'type' => $var['type'],
                'order_index' => $index + 1,
            ]);
        }
    }
}