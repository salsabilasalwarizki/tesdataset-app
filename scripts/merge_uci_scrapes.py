import pandas as pd
import numpy as np
import os
from pathlib import Path

# ================= KONFIGURASI =================
INPUT_DIR = Path("database/seeders/data")  
OUTPUT_FILE = INPUT_DIR / "uci_merged_master.csv"

FILES = [
    "uci_scrape_final.csv",
    "uci_table.csv",
    "uci_database.csv",
    "uci_scraped_data.csv",
    "uci_complete.csv"
]

STANDARD_COLS = [
    "name", "description", "characteristics", "feature_type", "num_instances",
    "num_features", "has_missing_values", "task", "subject_area", "year",
    "donated_date", "doi", "source_url", "download_url", "creators", "license",
    "citation_count", "image_url", "additional_info"
]

COLUMN_ALIASES = {
    "name": ["name", "title", "dataset_name", "item_page_title"],
    "description": ["abstract", "dataset_details", "additional_information", "description"],
    "creators": ["authors", "creator", "creators_1", "creators_2", "creators_3", "creators_4", "creators_5"],
    "num_instances": ["instances", "number_of_instances", "num_instances", "# instances"],
    "num_features": ["features", "number_of_features", "num_features", "# features", "attributes"],
    "doi": ["doi", "identifier"],
    "source_url": ["url", "datapage_url", "item_page_link"],
    "task": ["default_task", "associated_tasks", "task"],
    "subject_area": ["area", "subject_area"],
    "characteristics": ["data_types", "characteristics"],
    "feature_type": ["attribute_types", "feature_type"],
    "license": ["license", "license_text"],
    "citation_count": ["citations", "citation_count", "# citations"],
    "image_url": ["image", "image_url", "thumbnail"],
}

def find_column(df_columns, aliases):
    df_cols_lower = [c.lower().strip() for c in df_columns]
    for alias in aliases:
        if alias.lower() in df_cols_lower:
            idx = df_cols_lower.index(alias.lower())
            return df_columns[idx]
    return None

def clean_creators(series_list):
    combined = []
    for s in series_list:
        if s is not None and len(s) > 0:
            clean_s = s.astype(str).str.strip().replace(['nan', 'None', ''], np.nan)
            combined.append(clean_s)
    
    if not combined:
        return pd.Series([np.nan] * len(series_list[0]) if len(series_list) > 0 else [])
        
    merged = pd.concat(combined, axis=1).apply(lambda row: '; '.join(row.dropna().unique()), axis=1)
    return merged.replace('', np.nan)

def coalesce_columns(df, base_col, dup_col):
    """Gabungkan dua kolom, prioritaskan yang tidak NaN"""
    if base_col not in df.columns or dup_col not in df.columns:
        return
    
    # Pastikan keduanya adalah Series
    base_series = df[base_col]
    dup_series = df[dup_col]
    
    # Isi nilai yang kosong di base dengan nilai dari dup
    df[base_col] = base_series.where(base_series.notna(), dup_series)

def main():
    print("📂 Mencari file CSV di folder database/seeders/data...")
    dfs = []
    
    for f in FILES:
        path = INPUT_DIR / f
        if path.exists():
            try:
                df = pd.read_csv(path, dtype=str, encoding='utf-8', on_bad_lines='skip')
                if df.empty:
                    print(f"⚠️  {f} kosong.")
                    continue
                
                if df.columns[0].startswith('Unnamed'):
                    df.rename(columns={df.columns[0]: 'name'}, inplace=True)
                
                rename_map = {}
                for standard_col, aliases in COLUMN_ALIASES.items():
                    found_col = find_column(df.columns, aliases)
                    if found_col:
                        rename_map[found_col] = standard_col
                
                df.rename(columns=rename_map, inplace=True)
                
                cols_to_keep = [c for c in df.columns if c in STANDARD_COLS or 'creator' in c.lower() or c == 'authors']
                if 'name' not in cols_to_keep:
                    cols_to_keep.append('name')

                df = df[[c for c in cols_to_keep if c in df.columns]]
                dfs.append(df)
                print(f"✅ Dimuat: {f} ({len(df)} baris)")
            except Exception as e:
                print(f"❌ Error membaca {f}: {e}")
        else:
            print(f"⚠️  {f} tidak ditemukan, dilewati.")

    if not dfs:
        print("🛑 Tidak ada file valid.")
        return

    print("\n🔗 Menggabungkan data...")
    master = dfs[0]
    for i, df in enumerate(dfs[1:], 1):
        master['_join_key'] = master['name'].astype(str).str.strip().str.lower()
        df['_join_key'] = df['name'].astype(str).str.strip().str.lower()
        
        master = master.merge(df, on='_join_key', how='outer', suffixes=('', f'_dup{i}'))
        master.drop(columns=['_join_key'], inplace=True, errors='ignore')

    print("🧹 Membersihkan data & menghapus duplikat...")
    
    # Coalesce kolom duplikat
    cols_to_check = list(master.columns)
    for col in cols_to_check:
        if col.endswith('_dup'):
            base_col = col.replace('_dup', '')
            # Hapus angka di akhir
            import re
            base_col = re.sub(r'_dup\d+$', '', base_col)
            if base_col in master.columns:
                coalesce_columns(master, base_col, col)
                master.drop(columns=[col], inplace=True)

    # Gabungkan creators
    creator_cols = [c for c in master.columns if 'creator' in c.lower() or c == 'authors']
    if creator_cols:
        valid_creator_cols = [c for c in creator_cols if c in master.columns]
        if valid_creator_cols:
            master['creators'] = clean_creators([master[c] for c in valid_creator_cols])
            master.drop(columns=valid_creator_cols, inplace=True)

    # Parse numeric
    import re
    def parse_k(val):
        if pd.isna(val): return np.nan
        val = str(val).upper().replace(',', '')
        match = re.match(r'^([\d.]+)\s*([KMB])?$', val)
        if match:
            num = float(match.group(1))
            suffix = match.group(2)
            if suffix == 'K': return int(num * 1000)
            if suffix == 'M': return int(num * 1000000)
            if suffix == 'B': return int(num * 1000000000)
            return int(num)
        return val

    for col in ['num_instances', 'num_features', 'citation_count']:
        if col in master.columns:
            master[col] = master[col].apply(parse_k)

    # Hapus duplikat & baris kosong
    master = master.dropna(subset=['name'])
    master = master.drop_duplicates(subset=['name'], keep='first')
    
    # Susun kolom
    final_cols = [c for c in STANDARD_COLS if c in master.columns]
    other_cols = [c for c in master.columns if c not in final_cols]
    master = master[final_cols + other_cols]

    master.to_csv(OUTPUT_FILE, index=False, encoding='utf-8-sig')
    print(f"\n🎉 Selesai! File master tersimpan di: {OUTPUT_FILE}")
    print(f"📊 Total dataset unik: {len(master)}")
    print(f"📋 Kolom tersedia: {list(master.columns)}")

if __name__ == "__main__":
    main()