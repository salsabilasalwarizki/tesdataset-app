#!/usr/bin/env python3
"""
Complete UCI ML Repository Scraper
Mengambil metadata dataset DAN introductory paper dari archive.ics.uci.edu
"""

import os
import json
import time
import requests
import pandas as pd
from pathlib import Path
from tqdm import tqdm
from ucimlrepo import fetch_ucirepo
from datetime import datetime

# Configuration
OUTPUT_DIR = Path("../storage/app/uci_datasets")
METADATA_FILE = OUTPUT_DIR / "uci_metadata_complete.json"
DATASET_CSV = OUTPUT_DIR / "uci_datasets_export.csv"
PAPER_CSV = OUTPUT_DIR / "uci_papers_export.csv" # File baru untuk papers
DELAY_BETWEEN_REQUESTS = 1  # seconds

# UCI API endpoint untuk mendapatkan list dataset IDs (karena list_datasets() error di versi lama)
UCI_API_URL = "https://archive.ics.uci.edu/api/datasets"

class UCIScraper:
    def __init__(self, output_dir: Path):
        self.output_dir = output_dir
        self.output_dir.mkdir(parents=True, exist_ok=True)
        
    def get_all_dataset_ids(self):
        """Get list of all dataset IDs from UCI API"""
        print("📋 Fetching dataset list from UCI API...")
        try:
            response = requests.get(UCI_API_URL, timeout=30)
            response.raise_for_status()
            data = response.json()
            # Extract dataset IDs
            dataset_ids = [d['id'] for d in data.get('datasets', [])]
            print(f"✅ Found {len(dataset_ids)} datasets")
            return dataset_ids
        except Exception as e:
            print(f"❌ Error fetching dataset list: {e}")
            print("⚠️ Using fallback ID range 1-900...")
            return list(range(1, 901))
    
    def fetch_dataset_data(self, dataset_id: int):
        """Fetch metadata and introductory paper for a single dataset"""
        try:
            dataset = fetch_ucirepo(id=dataset_id)
            
            # 1. Extract Dataset Metadata
            dataset_info = {
                'dataset_id': dataset_id,
                'name': dataset.metadata.name,
                'description': dataset.metadata.abstract,
                'area': dataset.metadata.area,
                'task': dataset.metadata.task,
                'characteristics': dataset.metadata.characteristics,
                'feature_type': dataset.metadata.feature_type,
                'num_instances': dataset.metadata.num_instances,
                'num_features': dataset.metadata.num_features,
                'has_missing_values': dataset.metadata.has_missing_values,
                'year': dataset.metadata.year,
                'donated_date': dataset.metadata.donated_date,
                'doi': dataset.metadata.doi,
                'url': dataset.metadata.url,
                'download_url': dataset.metadata.download_url,
                'fetched_at': datetime.now().isoformat(),
            }
            
            # 2. Extract Introductory Paper (Jika ada)
            paper_info = None
            if hasattr(dataset.metadata, 'introductory_paper') and dataset.metadata.introductory_paper:
                raw_paper = dataset.metadata.introductory_paper
                
                # Handle jika formatnya dictionary atau string
                if isinstance(raw_paper, dict):
                    paper_info = {
                        'dataset_id': dataset_id,
                        'title': raw_paper.get('title'),
                        'authors': raw_paper.get('authors'),
                        'year': raw_paper.get('year'),
                        'venue': raw_paper.get('journal') or raw_paper.get('conference'),
                        'doi': raw_paper.get('doi'),
                        'url': raw_paper.get('url'),
                    }
                elif isinstance(raw_paper, str):
                    # Jika hanya string judul, simpan sebagai title saja
                    paper_info = {
                        'dataset_id': dataset_id,
                        'title': raw_paper,
                        'authors': None,
                        'year': None,
                        'venue': None,
                        'doi': None,
                        'url': None,
                    }
            
            return dataset_info, paper_info
            
        except Exception as e:
            # Skip dataset yang error (misal: ID tidak valid)
            if "404" in str(e) or "not found" in str(e).lower():
                return None, None
            print(f"⚠️ Error fetching dataset {dataset_id}: {e}")
            return None, None
    
    def scrape_all(self):
        """Main method to scrape all datasets and papers"""
        print(f"🚀 Starting complete UCI scrape...")
        print(f"📁 Output directory: {self.output_dir}")
        
        # Get all dataset IDs
        dataset_ids = self.get_all_dataset_ids()
        print(f"📊 Processing {len(dataset_ids)} dataset IDs")
        
        all_datasets = []
        all_papers = []
        successful = 0
        failed = 0
        
        # Process each dataset
        for dataset_id in tqdm(dataset_ids, desc="Processing datasets"):
            dataset_info, paper_info = self.fetch_dataset_data(dataset_id)
            
            if dataset_info and dataset_info.get('name'):
                all_datasets.append(dataset_info)
                successful += 1
                
                if paper_info and paper_info.get('title'):
                    all_papers.append(paper_info)
                
                if successful % 50 == 0:
                    self._save_progress(all_datasets, all_papers)
                    print(f"✅ Saved progress: {successful} datasets, {len(all_papers)} papers")
            else:
                failed += 1
            
            time.sleep(DELAY_BETWEEN_REQUESTS)
        
        # Final save
        self._save_progress(all_datasets, all_papers)
        
        # Summary
        print(f"\n✅ Scrape completed!")
        print(f"📊 Successful Datasets: {successful}/{len(dataset_ids)}")
        print(f"📄 Successful Papers: {len(all_papers)}")
        print(f"❌ Failed/Skipped: {failed}/{len(dataset_ids)}")
        print(f"💾 Datasets saved to: {DATASET_CSV}")
        print(f"📜 Papers saved to: {PAPER_CSV}")
        
        return all_datasets, all_papers
    
    def _save_progress(self, datasets_list: list, papers_list: list):
        """Save current progress to JSON and CSV"""
        # Save Datasets CSV
        if datasets_list:
            df_datasets = pd.DataFrame(datasets_list)
            # Clean up lists for CSV storage
            for col in ['characteristics', 'feature_type']:
                if col in df_datasets.columns:
                    df_datasets[col] = df_datasets[col].apply(lambda x: ', '.join(x) if isinstance(x, list) else x)
            
            df_datasets.to_csv(DATASET_CSV, index=False, encoding='utf-8')
        
        # Save Papers CSV
        if papers_list:
            df_papers = pd.DataFrame(papers_list)
            df_papers.to_csv(PAPER_CSV, index=False, encoding='utf-8')

if __name__ == "__main__":
    scraper = UCIScraper(OUTPUT_DIR)
    scraper.scrape_all()