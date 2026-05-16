@extends('layouts.app')
@section('title', 'Browse Datasets')

@section('content')
<div class="container-fluid py-4">
    <div class="row">
        <!-- Filters Sidebar -->
        <div class="col-lg-3 col-md-4">
            <div class="filters-sidebar">
                <h3 class="filters-title mb-4">Filters</h3>
                
                <!-- Search Form -->
                <form method="GET" action="{{ route('datasets.index') }}" id="filterForm">
                    
                    <!-- Search Input -->
                    <div class="filter-section mb-4">
                        <label class="form-label small fw-bold">Search</label>
                        <div class="input-group">
                            <input type="text" 
                                   class="form-control" 
                                   name="search" 
                                   placeholder="Search datasets..."
                                   value="{{ request('search') }}">
                            <button class="btn btn-primary" type="submit">
                                <i class="bi bi-search"></i>
                            </button>
                        </div>
                    </div>
                    
                    <!-- Keywords (Checkbox Multiple) -->
                    <div class="filter-section mb-3">
                        <div class="filter-header" data-bs-toggle="collapse" data-bs-target="#keywordsFilter">
                            <span>Keywords</span>
                            <i class="bi bi-chevron-up"></i>
                        </div>
                        <div id="keywordsFilter" class="collapse show">
                            <input type="text" 
                                   class="form-control form-control-sm mb-2" 
                                   id="keywordSearch"
                                   placeholder="Search keywords...">
                            <div class="keywords-list" style="max-height: 150px; overflow-y: auto;">
                                @foreach($keywords as $keyword)
                                <div class="form-check keyword-item">
                                    <input class="form-check-input" 
                                           type="checkbox" 
                                           name="keywords[]" 
                                           value="{{ $keyword->keyword_id }}"
                                           id="kw_{{ $keyword->keyword_id }}"
                                           {{ in_array($keyword->keyword_id, request('keywords', [])) ? 'checked' : '' }}>
                                    <label class="form-check-label" for="kw_{{ $keyword->keyword_id }}">
                                        {{ $keyword->keyword_name }}
                                    </label>
                                </div>
                                @endforeach
                            </div>
                        </div>
                    </div>
                    
                    <!-- Subject Area (Checkbox Multiple) -->
                    <div class="filter-section mb-3">
                        <div class="filter-header" data-bs-toggle="collapse" data-bs-target="#subjectAreaFilter">
                            <span>Subject Area</span>
                            <i class="bi bi-chevron-up"></i>
                        </div>
                        <div id="subjectAreaFilter" class="collapse show">
                            @foreach($subjectAreas as $area)
                            <div class="form-check">
                                <input class="form-check-input" 
                                       type="checkbox" 
                                       name="subject_area[]" 
                                       value="{{ $area->area_id }}"
                                       id="sa_{{ $area->area_id }}"
                                       {{ in_array($area->area_id, request('subject_area', [])) ? 'checked' : '' }}>
                                <label class="form-check-label" for="sa_{{ $area->area_id }}">
                                    {{ $area->area_name }}
                                </label>
                            </div>
                            @endforeach
                        </div>
                    </div>
                    
                    <!-- Task (Radio Single) -->
                    <div class="filter-section mb-3">
                        <div class="filter-header" data-bs-toggle="collapse" data-bs-target="#taskFilter">
                            <span>Task</span>
                            <i class="bi bi-chevron-up"></i>
                        </div>
                        <div id="taskFilter" class="collapse show">
                            <div class="form-check">
                                <input class="form-check-input" 
                                       type="radio" 
                                       name="task" 
                                       value=""
                                       id="task_all"
                                       {{ !request('task') ? 'checked' : '' }}>
                                <label class="form-check-label" for="task_all">All Tasks</label>
                            </div>
                            @foreach($tasks as $task)
                            <div class="form-check">
                                <input class="form-check-input" 
                                       type="radio" 
                                       name="task" 
                                       value="{{ $task->task_id }}"
                                       id="task_{{ $task->task_id }}"
                                       {{ request('task') == $task->task_id ? 'checked' : '' }}>
                                <label class="form-check-label" for="task_{{ $task->task_id }}">
                                    {{ $task->task_name }}
                                </label>
                            </div>
                            @endforeach
                        </div>
                    </div>
                    
                    <!-- Data Type (Radio Single) -->
                    <div class="filter-section mb-3">
                        <div class="filter-header" data-bs-toggle="collapse" data-bs-target="#dataTypeFilter">
                            <span>Data Type</span>
                            <i class="bi bi-chevron-up"></i>
                        </div>
                        <div id="dataTypeFilter" class="collapse show">
                            <div class="form-check">
                                <input class="form-check-input" 
                                       type="radio" 
                                       name="data_type" 
                                       value=""
                                       id="dt_all"
                                       {{ !request('data_type') ? 'checked' : '' }}>
                                <label class="form-check-label" for="dt_all">All Types</label>
                            </div>
                            @php
                                $dataTypes = ['Image', 'Multivariate', 'Sequential', 'Tabular', 'Text', 'Time-Series', 'Other'];
                            @endphp
                            @foreach($dataTypes as $type)
                            <div class="form-check">
                                <input class="form-check-input" 
                                       type="radio" 
                                       name="data_type" 
                                       value="{{ $type }}"
                                       id="dt_{{ str_replace([' ', '-'], '', strtolower($type)) }}"
                                       {{ request('data_type') == $type ? 'checked' : '' }}>
                                <label class="form-check-label" for="dt_{{ str_replace([' ', '-'], '', strtolower($type)) }}">
                                    {{ $type }}
                                </label>
                            </div>
                            @endforeach
                        </div>
                    </div>
                    
                    <!-- # Instances Range -->
                    <div class="filter-section mb-3">
                        <div class="filter-header" data-bs-toggle="collapse" data-bs-target="#instancesFilter">
                            <span># Instances</span>
                            <i class="bi bi-chevron-up"></i>
                        </div>
                        <div id="instancesFilter" class="collapse show">
                            <label class="small text-muted">Min: <span id="instancesValue">{{ number_format(request('instances_min', $stats['min_instances'])) }}</span></label>
                            <input type="range" 
                                   class="form-range" 
                                   name="instances_min" 
                                   min="{{ $stats['min_instances'] }}" 
                                   max="{{ $stats['max_instances'] }}"
                                   value="{{ request('instances_min', $stats['min_instances']) }}"
                                   id="instancesRange">
                            <div class="d-flex justify-content-between small text-muted">
                                <span>{{ number_format($stats['min_instances']) }}</span>
                                <span>{{ number_format($stats['max_instances']) }}</span>
                            </div>
                        </div>
                    </div>
                    
                    <!-- # Features Range -->
                    <div class="filter-section mb-3">
                        <div class="filter-header" data-bs-toggle="collapse" data-bs-target="#featuresFilter">
                            <span># Features</span>
                            <i class="bi bi-chevron-up"></i>
                        </div>
                        <div id="featuresFilter" class="collapse show">
                            <label class="small text-muted">Min: <span id="featuresValue">{{ number_format(request('features_min', $stats['min_features'])) }}</span></label>
                            <input type="range" 
                                   class="form-range" 
                                   name="features_min" 
                                   min="{{ $stats['min_features'] }}" 
                                   max="{{ $stats['max_features'] }}"
                                   value="{{ request('features_min', $stats['min_features']) }}"
                                   id="featuresRange">
                            <div class="d-flex justify-content-between small text-muted">
                                <span>{{ number_format($stats['min_features']) }}</span>
                                <span>{{ number_format($stats['max_features']) }}</span>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Feature Type (Checkbox Multiple) -->
                    <div class="filter-section mb-3">
                        <div class="filter-header" data-bs-toggle="collapse" data-bs-target="#featureTypeFilter">
                            <span>Feature Type</span>
                            <i class="bi bi-chevron-up"></i>
                        </div>
                        <div id="featureTypeFilter" class="collapse show">
                            @php $featureTypes = ['Numerical', 'Categorical', 'Real', 'Integer', 'Text']; @endphp
                            @foreach($featureTypes as $type)
                            <div class="form-check">
                                <input class="form-check-input" 
                                       type="checkbox" 
                                       name="feature_type[]" 
                                       value="{{ $type }}"
                                       id="ft_{{ strtolower($type) }}"
                                       {{ in_array($type, request('feature_type', [])) ? 'checked' : '' }}>
                                <label class="form-check-label" for="ft_{{ strtolower($type) }}">
                                    {{ $type }}
                                </label>
                            </div>
                            @endforeach
                        </div>
                    </div>
                    
                    <!-- Action Buttons -->
                    <div class="mt-4 d-grid gap-2">
                        <button type="submit" class="btn btn-primary">
                            <i class="bi bi-funnel me-2"></i>Apply Filters
                        </button>
                        <a href="{{ route('datasets.index') }}" class="btn btn-outline-secondary">
                            <i class="bi bi-x-circle me-2"></i>Clear All
                        </a>
                    </div>
                </form>
            </div>
        </div>
        
        <!-- Main Content -->
        <div class="col-lg-9 col-md-8">
            <h2 class="mb-4">Browse Datasets</h2>
            
            <!-- Sort and View Options -->
            <div class="d-flex justify-content-between align-items-center mb-4">
                <div class="btn-group">
                    <button class="btn btn-outline-secondary dropdown-toggle" 
                            type="button" 
                            data-bs-toggle="dropdown">
                        <i class="bi bi-sort-down me-2"></i>
                        Sort: 
                        @php
                            $sortLabels = [
                                'view_count' => '# Views',
                                'name' => 'Name',
                                'num_instances' => '# Instances',
                                'num_features' => '# Features',
                                'donated_date' => 'Date',
                            ];
                            $currentSort = request('sort', 'view_count');
                        @endphp
                        {{ $sortLabels[$currentSort] ?? '# Views' }}
                    </button>
                    <ul class="dropdown-menu">
                        <li><a class="dropdown-item {{ $currentSort == 'view_count' ? 'active' : '' }}" 
                               href="{{ request()->fullUrlWithQuery(['sort' => 'view_count', 'order' => 'desc']) }}">
                            # Views, DESC
                        </a></li>
                        <li><a class="dropdown-item {{ $currentSort == 'name' ? 'active' : '' }}" 
                               href="{{ request()->fullUrlWithQuery(['sort' => 'name', 'order' => 'asc']) }}">
                            Name, A-Z
                        </a></li>
                        <li><a class="dropdown-item {{ $currentSort == 'num_instances' ? 'active' : '' }}" 
                               href="{{ request()->fullUrlWithQuery(['sort' => 'num_instances', 'order' => 'desc']) }}">
                            # Instances, DESC
                        </a></li>
                        <li><a class="dropdown-item {{ $currentSort == 'num_features' ? 'active' : '' }}" 
                               href="{{ request()->fullUrlWithQuery(['sort' => 'num_features', 'order' => 'desc']) }}">
                            # Features, DESC
                        </a></li>
                        <li><a class="dropdown-item {{ $currentSort == 'donated_date' ? 'active' : '' }}" 
                               href="{{ request()->fullUrlWithQuery(['sort' => 'donated_date', 'order' => 'desc']) }}">
                            Date Donated, Newest
                        </a></li>
                    </ul>
                </div>
                
                <!-- Expand/Collapse All -->
                <button class="btn btn-primary" id="toggleExpandAll">
                    <i class="bi bi-eye me-2" id="expandIcon"></i>
                    <span id="expandText">EXPAND ALL</span>
                </button>
            </div>
            
            <!-- Active Filters Tags -->
            @if(request()->anyFilled(['search', 'keywords', 'subject_area', 'task', 'data_type', 'instances_min', 'features_min', 'feature_type']))
            <div class="active-filters mb-3">
                <small class="text-muted">Active filters:</small>
                <div class="d-flex flex-wrap gap-2 mt-1">
                    @if(request('search'))
                    <span class="badge bg-primary d-flex align-items-center gap-1">
                        Search: "{{ request('search') }}"
                        <a href="{{ request()->fullUrlWithQuery(['search' => null]) }}" class="text-white text-decoration-none ms-1">&times;</a>
                    </span>
                    @endif
                    @foreach(request('keywords', []) as $kwId)
                        @php $kw = $keywords->firstWhere('keyword_id', $kwId); @endphp
                        @if($kw)
                        <span class="badge bg-info d-flex align-items-center gap-1">
                            {{ $kw->keyword_name }}
                            <a href="{{ request()->fullUrlWithQuery(['keywords' => array_diff(request('keywords', []), [$kwId])]) }}" class="text-white text-decoration-none ms-1">&times;</a>
                        </span>
                        @endif
                    @endforeach
                    @if(request('task'))
                        @php $task = $tasks->firstWhere('task_id', request('task')); @endphp
                        @if($task)
                        <span class="badge bg-success d-flex align-items-center gap-1">
                            Task: {{ $task->task_name }}
                            <a href="{{ request()->fullUrlWithQuery(['task' => null]) }}" class="text-white text-decoration-none ms-1">&times;</a>
                        </span>
                        @endif
                    @endif
                </div>
            </div>
            @endif
            
            <!-- Datasets List -->
            <div class="datasets-list">
                @forelse($datasets as $dataset)
                <div class="dataset-card card mb-3" data-dataset-id="{{ $dataset->dataset_id }}">
                    <div class="card-body">
                        <div class="row">
                            <!-- Thumbnail -->
                            <div class="col-md-2 text-center">
                                @php
                                    $additional = json_decode($dataset->additional_info ?? '{}', true);
                                    $imageUrl = $additional['thumbnail_url'] ?? null;
                                @endphp
                                @if($imageUrl)
                                    <img src="{{ $imageUrl }}" 
                                         alt="{{ $dataset->name }}" 
                                         class="img-fluid rounded"
                                         style="max-height: 80px; object-fit: cover;"
                                         onerror="this.src='{{ asset('images/placeholder.png') }}'">
                                @elseif($dataset->files->first())
                                    <img src="{{ asset('storage/' . $dataset->files->first()->filename) }}" 
                                         alt="{{ $dataset->name }}" 
                                         class="img-fluid rounded"
                                         style="max-height: 80px; object-fit: cover;">
                                @else
                                    <div class="bg-primary bg-opacity-10 rounded d-flex align-items-center justify-content-center" 
                                         style="height: 80px;">
                                        <i class="bi bi-database text-primary fs-1"></i>
                                    </div>
                                @endif
                            </div>
                            
                            <!-- Content -->
                            <div class="col-md-10">
                                <h5 class="card-title mb-1">
                                    <a href="{{ route('datasets.show', $dataset) }}" class="text-decoration-none text-dark">
                                        {{ $dataset->name }}
                                    </a>
                                </h5>
                                <p class="card-text text-muted small mb-2">
                                    {{ Str::limit(strip_tags($dataset->description), 120) }}
                                </p>
                                
                                <!-- Meta Badges -->
                                <div class="d-flex flex-wrap gap-2 mb-2">
                                    @if($dataset->task)
                                    <span class="badge bg-primary-subtle text-primary">
                                        <i class="bi bi-search me-1"></i>{{ $dataset->task->task_name }}
                                    </span>
                                    @endif
                                    @if($dataset->subjectArea)
                                    <span class="badge bg-success-subtle text-success">
                                        <i class="bi bi-geo-alt me-1"></i>{{ $dataset->subjectArea->area_name }}
                                    </span>
                                    @endif
                                    @if($dataset->num_instances)
                                    <span class="badge bg-info-subtle text-info">
                                        <i class="bi bi-table me-1"></i>{{ number_format($dataset->num_instances) }} instances
                                    </span>
                                    @endif
                                    @if($dataset->num_features)
                                    <span class="badge bg-warning-subtle text-warning">
                                        <i class="bi bi-grid me-1"></i>{{ number_format($dataset->num_features) }} features
                                    </span>
                                    @endif
                                </div>
                                
                                <!-- Actions & Toggle -->
                                <div class="d-flex justify-content-between align-items-center">
                                    <div class="dataset-actions">
                                        <a href="{{ route('datasets.show', $dataset) }}" class="btn btn-sm btn-outline-primary">
                                            <i class="bi bi-eye me-1"></i>View
                                        </a>
                                        @if($dataset->files->first())
                                        <a href="{{ route('datasets.download', [$dataset, $dataset->files->first()]) }}" 
                                           class="btn btn-sm btn-outline-success">
                                            <i class="bi bi-download me-1"></i>Download
                                        </a>
                                        @endif
                                    </div>
                                    <button class="btn btn-sm btn-link text-decoration-none p-0" 
                                            onclick="toggleCard({{ $dataset->dataset_id }})"
                                            aria-label="Toggle details">
                                        <i class="bi bi-chevron-down" id="icon-{{ $dataset->dataset_id }}"></i>
                                    </button>
                                </div>
                            </div>
                        </div>
                        
                        <!-- Expanded Detail Section -->
                        <div class="dataset-detail collapse mt-3 pt-3 border-top" id="detail-{{ $dataset->dataset_id }}">
                            <div class="row g-3">
                                <div class="col-md-4">
                                    <strong class="d-block small text-primary">
                                        <i class="bi bi-diagram-3 me-1"></i>Feature Type
                                    </strong>
                                    <span class="small">{{ $dataset->feature_type ?? 'N/A' }}</span>
                                </div>
                                <div class="col-md-4">
                                    <strong class="d-block small text-primary">
                                        <i class="bi bi-calendar me-1"></i>Date Donated
                                    </strong>
                                    <span class="small">{{ $dataset->donated_date?->format('M j, Y') ?? 'N/A' }}</span>
                                </div>
                                <div class="col-md-4">
                                    <strong class="d-block small text-primary">
                                        <i class="bi bi-eye me-1"></i>Views
                                    </strong>
                                    <span class="small">{{ number_format($dataset->view_count ?? 0) }}</span>
                                </div>
                            </div>
                            
                            @if($dataset->keywords->isNotEmpty())
                            <div class="mt-3">
                                <strong class="d-block small text-primary mb-2">
                                    <i class="bi bi-tags me-1"></i>Keywords
                                </strong>
                                <div class="d-flex flex-wrap gap-1">
                                    @foreach($dataset->keywords->take(8) as $keyword)
                                    <span class="badge bg-light text-dark border">{{ $keyword->keyword_name }}</span>
                                    @endforeach
                                    @if($dataset->keywords->count() > 8)
                                    <span class="badge bg-light text-dark border">+{{ $dataset->keywords->count() - 8 }} more</span>
                                    @endif
                                </div>
                            </div>
                            @endif
                            
                            @if($dataset->creators->isNotEmpty())
                            <div class="mt-3">
                                <strong class="d-block small text-primary mb-2">
                                    <i class="bi bi-people me-1"></i>Creators
                                </strong>
                                <span class="small">{{ $dataset->creators->pluck('name')->join(', ') }}</span>
                            </div>
                            @endif
                        </div>
                    </div>
                </div>
                @empty
                <div class="alert alert-info">
                    <i class="bi bi-info-circle me-2"></i>
                    No datasets found. Try adjusting your filters or <a href="{{ route('datasets.index') }}">clear all filters</a>.
                </div>
                @endforelse
            </div>
            
            <!-- Pagination with Query Strings -->
            @if($datasets->hasPages())
            <div class="mt-4">
                {{ $datasets->withQueryString()->links() }}
            </div>
            @endif
        </div>
    </div>
</div>
@endsection

@push('styles')
<style>
    .filters-sidebar {
        background: white;
        padding: 1.5rem;
        border-radius: 12px;
        box-shadow: 0 2px 8px rgba(0,0,0,0.08);
        position: sticky;
        top: 20px;
    }
    
    .filters-title {
        color: #0077b6;
        font-weight: 700;
        font-size: 1.25rem;
    }
    
    .filter-section {
        border-bottom: 1px solid #e9ecef;
        padding-bottom: 1rem;
    }
    
    .filter-section:last-child {
        border-bottom: none;
    }
    
    .filter-header {
        display: flex;
        justify-content: space-between;
        align-items: center;
        cursor: pointer;
        font-weight: 600;
        color: #333;
        padding: 0.25rem 0;
    }
    
    .filter-header i {
        transition: transform 0.2s;
    }
    
    .filter-header.collapsed i {
        transform: rotate(-90deg);
    }
    
    .keyword-item {
        display: none;
    }
    
    .keyword-item.show {
        display: block;
    }
    
    .dataset-card {
        transition: box-shadow 0.2s, transform 0.2s;
        border: 1px solid #e9ecef;
    }
    
    .dataset-card:hover {
        box-shadow: 0 4px 16px rgba(0,0,0,0.1);
        transform: translateY(-2px);
    }
    
    .meta-item {
        font-size: 0.85rem;
        color: #666;
    }
    
    .form-range::-webkit-slider-thumb {
        background: #0077b6;
    }
    
    .form-range::-moz-range-thumb {
        background: #0077b6;
    }
    
    .dataset-detail {
        background-color: #f8f9fa;
        border-radius: 8px;
        padding: 1rem;
    }
    
    .badge {
        font-weight: 500;
        font-size: 0.75rem;
    }
    
    .rotate-icon {
        transform: rotate(180deg);
        transition: transform 0.3s;
    }
    
    .active-filters .badge {
        font-size: 0.8rem;
        padding: 0.4em 0.6em;
    }
    
    .active-filters .badge a:hover {
        opacity: 0.8;
    }
</style>
@endpush

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function() {
    // 1. Range slider value updates
    const instancesRange = document.getElementById('instancesRange');
    const instancesValue = document.getElementById('instancesValue');
    if (instancesRange && instancesValue) {
        instancesRange.addEventListener('input', function() {
            instancesValue.textContent = parseInt(this.value).toLocaleString();
        });
    }
    
    const featuresRange = document.getElementById('featuresRange');
    const featuresValue = document.getElementById('featuresValue');
    if (featuresRange && featuresValue) {
        featuresRange.addEventListener('input', function() {
            featuresValue.textContent = parseInt(this.value).toLocaleString();
        });
    }
    
    // 2. Keyword search filter
    const keywordSearch = document.getElementById('keywordSearch');
    const keywordItems = document.querySelectorAll('.keyword-item');
    if (keywordSearch) {
        keywordSearch.addEventListener('input', function() {
            const term = this.value.toLowerCase();
            keywordItems.forEach(item => {
                const label = item.querySelector('label').textContent.toLowerCase();
                if (label.includes(term)) {
                    item.classList.add('show');
                } else {
                    item.classList.remove('show');
                }
            });
        });
    }
    
    // 3. Toggle individual card
    window.toggleCard = function(datasetId) {
        const detail = document.getElementById('detail-' + datasetId);
        const icon = document.getElementById('icon-' + datasetId);
        const bsCollapse = bootstrap.Collapse.getOrCreateInstance(detail, {toggle: false});
        
        if (detail.classList.contains('show')) {
            bsCollapse.hide();
            icon.classList.remove('rotate-icon');
        } else {
            bsCollapse.show();
            icon.classList.add('rotate-icon');
        }
    };
    
    // 4. Toggle all cards
    let allExpanded = false;
    const toggleBtn = document.getElementById('toggleExpandAll');
    if (toggleBtn) {
        toggleBtn.addEventListener('click', function() {
            allExpanded = !allExpanded;
            const expandIcon = document.getElementById('expandIcon');
            const expandText = document.getElementById('expandText');
            
            document.querySelectorAll('.dataset-detail').forEach((detail, index) => {
                const icon = detail.closest('.dataset-card').querySelector('[id^="icon-"]');
                const bsCollapse = bootstrap.Collapse.getOrCreateInstance(detail, {toggle: false});
                
                if (allExpanded) {
                    bsCollapse.show();
                    icon?.classList.add('rotate-icon');
                } else {
                    bsCollapse.hide();
                    icon?.classList.remove('rotate-icon');
                }
            });
            
            if (allExpanded) {
                expandIcon.className = 'bi bi-eye-slash me-2';
                expandText.textContent = 'COLLAPSE ALL';
            } else {
                expandIcon.className = 'bi bi-eye me-2';
                expandText.textContent = 'EXPAND ALL';
            }
        });
    }
    
    // 5. Auto-submit on filter change (optional - uncomment if desired)
    // document.querySelectorAll('.form-check-input').forEach(input => {
    //     input.addEventListener('change', function() {
    //         document.getElementById('filterForm').submit();
    //     });
    // });
});
</script>
@endpush