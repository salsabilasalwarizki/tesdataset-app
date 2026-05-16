<?php

namespace App\Http\Controllers;

use App\Models\{Dataset, Task, SubjectArea, Keyword, License, Creator, File};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DatasetController extends Controller
{
    /**
     * Display a listing of datasets with filters, search, and sorting
     */
    public function index(Request $request)
    {
        // Get filter options (cached for performance)
        $tasks = Task::orderBy('task_name')->get();
        $subjectAreas = SubjectArea::orderBy('area_name')->get();
        $keywords = Keyword::orderBy('keyword_name')->take(50)->get(); // Limit for sidebar
        
        // Build query with eager loading
        $query = Dataset::with(['task', 'subjectArea', 'keywords', 'creators', 'doi', 'license']);
        
        // 1. Search: name, description, OR keywords
        if ($request->filled('search')) {
            $search = trim($request->search);
            $query->where(function($q) use ($search) {
                $q->where('name', 'LIKE', "%{$search}%")
                  ->orWhere('description', 'LIKE', "%{$search}%")
                  ->orWhereHas('keywords', function($kq) use ($search) {
                      $kq->where('keyword_name', 'LIKE', "%{$search}%");
                  });
            });
        }
        
        // 2. Filter by Task (single select)
        if ($request->filled('task')) {
            $query->where('task_id', $request->task);
        }
        
        // 3. Filter by Subject Area (single or multiple)
        if ($request->filled('subject_area')) {
            $areas = is_array($request->subject_area) 
                ? $request->subject_area 
                : [$request->subject_area];
            $query->whereIn('subject_area_id', $areas);
        }
        
        // 4. Filter by Data Type / Characteristics
        if ($request->filled('data_type')) {
            $dataType = $request->data_type;
            $query->where(function($q) use ($dataType) {
                $q->where('characteristics', 'LIKE', "%{$dataType}%")
                  ->orWhere('feature_type', 'LIKE', "%{$dataType}%");
            });
        }
        
        // 5. Filter by Keywords (multiple)
        if ($request->filled('keywords') && is_array($request->keywords)) {
            $query->whereHas('keywords', function($q) use ($request) {
                $q->whereIn('keyword_id', $request->keywords);
            });
        }
        
        // 6. Filter by Feature Type
        if ($request->filled('feature_type')) {
            $types = is_array($request->feature_type) 
                ? $request->feature_type 
                : [$request->feature_type];
            $query->where(function($q) use ($types) {
                foreach ($types as $type) {
                    $q->orWhere('feature_type', 'LIKE', "%{$type}%");
                }
            });
        }
        
        // 7. Filter by # Instances (range)
        if ($request->filled('instances_min')) {
            $query->where('num_instances', '>=', (int) $request->instances_min);
        }
        if ($request->filled('instances_max')) {
            $query->where('num_instances', '<=', (int) $request->instances_max);
        }
        
        // 8. Filter by # Features (range)
        if ($request->filled('features_min')) {
            $query->where('num_features', '>=', (int) $request->features_min);
        }
        if ($request->filled('features_max')) {
            $query->where('num_features', '<=', (int) $request->features_max);
        }
        
        // 9. Filter by Has Missing Values
        if ($request->filled('has_missing')) {
            $query->where('has_missing_values', filter_var($request->has_missing, FILTER_VALIDATE_BOOLEAN));
        }
        
        // 10. Sorting
        $sortBy = $request->get('sort', 'view_count');
        $sortOrder = $request->get('order', 'desc') === 'asc' ? 'asc' : 'desc';
        
        $allowedSorts = [
            'name' => 'name',
            'views' => 'view_count',
            'instances' => 'num_instances',
            'features' => 'num_features',
            'donated_date' => 'donated_date',
            'citations' => 'citation_count',
            'downloads' => 'download_count',
        ];
        
        $sortColumn = $allowedSorts[$sortBy] ?? 'view_count';
        $query->orderBy($sortColumn, $sortOrder);
        
        // 11. Pagination with query strings preserved
        $perPage = $request->get('per_page', 20);
        $datasets = $query->paginate($perPage)->withQueryString();
        
        // 12. Get statistics for filter ranges (respecting current filters)
        $statsQuery = Dataset::query();
        
        // Apply same filters to stats query (except pagination/sorting)
        if ($request->filled('task')) {
            $statsQuery->where('task_id', $request->task);
        }
        if ($request->filled('subject_area')) {
            $areas = is_array($request->subject_area) ? $request->subject_area : [$request->subject_area];
            $statsQuery->whereIn('subject_area_id', $areas);
        }
        
        $stats = [
            'min_instances' => $statsQuery->min('num_instances') ?? 0,
            'max_instances' => $statsQuery->max('num_instances') ?? 1000000,
            'min_features' => $statsQuery->min('num_features') ?? 0,
            'max_features' => $statsQuery->max('num_features') ?? 10000,
        ];
        
        return view('datasets.index', compact(
            'datasets',
            'tasks',
            'subjectAreas',
            'keywords',
            'stats'
        ));
    }
    
    /**
     * Display the specified dataset
     */
    public function show(Dataset $dataset)
    {
        // Load all relationships with selective columns for performance
        $dataset->load([
            'task' => fn($q) => $q->select('task_id', 'task_name'),
            'subjectArea' => fn($q) => $q->select('area_id', 'area_name'),
            'license' => fn($q) => $q->select('license_id', 'license_name', 'license_url', 'description'),
            'doi' => fn($q) => $q->select('doi_id', 'doi_string', 'resolution_url'),
            'creators' => fn($q) => $q->select('creator_id', 'name', 'email', 'affiliation')
                                ->withPivot('contribution_role'),
            'keywords' => fn($q) => $q->select('keyword_id', 'keyword_name'),
            'papers' => fn($q) => $q->select('paper_id', 'title', 'authors', 'publication_year', 'venue', 'paper_url'),
            'files' => fn($q) => $q->select('file_id', 'dataset_id', 'filename', 'original_filename', 'file_format', 'file_size', 'is_primary'),
            'variables' => fn($q) => $q->select('variable_id', 'dataset_id', 'variable_name', 'role', 'type', 'description', 'units', 'has_missing')->orderBy('order_index'),
        ]);
        
        // Increment view count (async-friendly)
        $dataset->increment('view_count');
        
        // Get related datasets (same task or subject area)
        $relatedDatasets = Dataset::where(function($q) use ($dataset) {
                $q->where('task_id', $dataset->task_id)
                  ->orWhere('subject_area_id', $dataset->subject_area_id);
            })
            ->where('dataset_id', '!=', $dataset->dataset_id)
            ->where('status', 'approved')
            ->where('is_public', true)
            ->orderBy('view_count', 'desc')
            ->take(4)
            ->get(['dataset_id', 'name', 'view_count']);
        
        return view('datasets.show', compact('dataset', 'relatedDatasets'));
    }
    
    /**
     * Download dataset file
     */
    public function download(Dataset $dataset, File $file)
    {
        // Verify file belongs to dataset
        if ($file->dataset_id !== $dataset->dataset_id) {
            abort(404);
        }
        
        // Check if file exists
        $filePath = Storage::disk('public')->path($file->filename);
        
        if (!Storage::disk('public')->exists($file->filename)) {
            return redirect()->back()->with('error', 'File not found on server.');
        }
        
        // Increment download count
        $dataset->increment('download_count');
        $file->increment('download_count');
        
        // Stream download for large files
        return Storage::disk('public')->download(
            $file->filename, 
            $file->original_filename,
            [
                'Content-Type' => $file->mime_type ?? 'application/octet-stream',
                'Content-Disposition' => "attachment; filename=\"{$file->original_filename}\"",
            ]
        );
    }
    
    /**
     * API: Get dataset details as JSON
     */
    public function apiShow(Dataset $dataset)
    {
        $dataset->load(['task', 'subjectArea', 'license', 'doi', 'creators', 'keywords']);
        
        $dataset->increment('view_count');
        
        return response()->json([
            'success' => true,
            'data' => $dataset->append(['citation', 'short_description', 'slug']),
        ]);
    }
    
    /**
     * API: Search datasets
     */
    public function apiSearch(Request $request)
    {
        $query = Dataset::with(['task', 'subjectArea', 'keywords']);
        
        if ($request->filled('q')) {
            $search = $request->q;
            $query->where(function($q) use ($search) {
                $q->where('name', 'LIKE', "%{$search}%")
                  ->orWhere('description', 'LIKE', "%{$search}%");
            });
        }
        
        if ($request->filled('task_id')) {
            $query->where('task_id', $request->task_id);
        }
        
        $results = $query->limit($request->get('limit', 10))->get();
        
        return response()->json([
            'success' => true,
            'data' => $results,
            'count' => $results->count(),
        ]);
    }
    
    /**
     * Export dataset metadata as CSV
     */
    public function export(Dataset $dataset)
    {
        $filename = Str::slug($dataset->name) . '-metadata.csv';
        
        $headers = [
            "Content-type" => "text/csv",
            "Content-Disposition" => "attachment; filename={$filename}",
            "Pragma" => "no-cache",
            "Cache-Control" => "must-revalidate, post-check=0, pre-check=0",
            "Expires" => "0",
        ];
        
        $columns = [
            'Dataset Name', 'Description', 'Characteristics', 'Feature Type',
            'Instances', 'Features', 'Has Missing Values', 'Task', 'Subject Area',
            'Donated Date', 'DOI', 'License', 'Creators', 'Keywords', 'View Count', 'Citation Count'
        ];
        
        $callback = function() use ($dataset, $columns) {
            $file = fopen('php://output', 'w');
            
            // Write headers
            fputcsv($file, $columns);
            
            // Write data row
            fputcsv($file, [
                $dataset->name,
                strip_tags($dataset->description),
                $dataset->characteristics,
                $dataset->feature_type,
                $dataset->num_instances,
                $dataset->num_features,
                $dataset->has_missing_values ? 'Yes' : 'No',
                $dataset->task?->task_name,
                $dataset->subjectArea?->area_name,
                $dataset->donated_date?->format('Y-m-d'),
                $dataset->doi?->doi_string,
                $dataset->license?->license_name,
                $dataset->creators->pluck('name')->join('; '),
                $dataset->keywords->pluck('keyword_name')->join('; '),
                $dataset->view_count,
                $dataset->citation_count,
            ]);
            
            fclose($file);
        };
        
        return new StreamedResponse($callback, 200, $headers);
    }
    
    /**
     * Get citation format for dataset
     */
    public function citation(Dataset $dataset)
    {
        $formats = [
            'bibtex' => $this->generateBibTeX($dataset),
            'apa' => $this->generateAPA($dataset),
            'mla' => $this->generateMLA($dataset),
        ];
        
        return response()->json([
            'success' => true,
            'data' => $formats,
        ]);
    }
    
    /**
     * Generate BibTeX citation
     */
    private function generateBibTeX(Dataset $dataset): string
    {
        $creators = $dataset->creators->pluck('name')->join(' and ');
        $year = $dataset->donated_date?->year ?? date('Y');
        $url = route('datasets.show', $dataset, true);
        $doi = $dataset->doi?->doi_string ? "\n  doi = {{$dataset->doi->doi_string}}," : '';
        
        return <<<BIBTEX
@dataset{$dataset->dataset_id},
  title = {{$dataset->name}},
  author = {$creators},
  year = {$year},
  publisher = {UCI Machine Learning Repository},
  url = {$url},{$doi}
}
BIBTEX;
    }
    
    /**
     * Generate APA citation
     */
    private function generateAPA(Dataset $dataset): string
    {
        $creators = $dataset->creators->pluck('name')->join(', ');
        $year = $dataset->donated_date?->year ?? 'n.d.';
        $doi = $dataset->doi?->doi_string ? "https://doi.org/{$dataset->doi->doi_string}" : route('datasets.show', $dataset, true);
        
        return "{$creators} ({$year}). <em>{$dataset->name}</em> [Dataset]. UCI Machine Learning Repository. {$doi}";
    }
    
    /**
     * Generate MLA citation
     */
    private function generateMLA(Dataset $dataset): string
    {
        $creators = $dataset->creators->pluck('name')->first() ?? 'UCI Repository';
        $year = $dataset->donated_date?->year ?? date('Y');
        $url = route('datasets.show', $dataset, true);
        
        return "{$creators}. \"{$dataset->name}.\" UCI Machine Learning Repository, {$year}, {$url}. Accessed " . date('d M Y') . ".";
    }
}