# 🚮 HAPUS FILE TIDAK PENTING - COPY PASTE KE POWERSHELL

## Files di Root yang Akan Dihapus (10 File):
```
FIX_GIT_PUSH.md
GIT_COMMIT_INSTRUCTIONS.md
HAPUS_FILE_TIDAK_PENTING.md
INSTRUKSI_COMMIT.md
plant.md
PROGRESS.md
TESTING_RATE_LIMITER.md
TESTING_RATE_LIMITER_DOCKER.md
UX_ENHANCEMENT.md
VERIFICATION_TESTING.md
```

## Files yang DIHAPUS (JANGAN DIHAPUS):
- `README.md` ✅ TETAP
- `AGENTS.md` ✅ TETAP (PENTING - Panduan AI)

---

## 🚀 COPY PASTE COMMAND INI:

```powershell
cd D:\Projek\sistem_infromasi_bimbel

# Hapus 10 file tidak penting
Remove-Item "FIX_GIT_PUSH.md" -Force
Remove-Item "GIT_COMMIT_INSTRUCTIONS.md" -Force
Remove-Item "HAPUS_FILE_TIDAK_PENTING.md" -Force
Remove-Item "INSTRUKSI_COMMIT.md" -Force
Remove-Item "plant.md" -Force
Remove-Item "PROGRESS.md" -Force
Remove-Item "TESTING_RATE_LIMITER.md" -Force
Remove-Item "TESTING_RATE_LIMITER_DOCKER.md" -Force
Remove-Item "UX_ENHANCEMENT.md" -Force
Remove-Item "VERIFICATION_TESTING.md" -Force

# Verifikasi tersisa
Get-ChildItem *.md
```

## ✅ Setelah Itu, Commit & Push:

```powershell
git add -A
git commit -m "chore: cleanup documentation files, remove internal guides"
git push
```

---

**Segera copy-paste command di atas ke PowerShell!** 🚀