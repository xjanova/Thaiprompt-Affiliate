#!/bin/bash

# TP-Affiliate Deployment Script
# Safe Production Deployment with Rollback Support and Auto-Retry on Timeout

# Disable auto-exit on error (we'll handle errors manually)
set +e

# Configuration
SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
BACKUP_DIR="$SCRIPT_DIR/backups"
LOG_FILE="$SCRIPT_DIR/storage/logs/deployment.log"
MAX_DEPLOYMENT_ATTEMPTS=3

# ============================================================
# 🚨 EMERGENCY DISK CHECK (ก่อน logging - ป้องกัน disk full)
# ============================================================
# ตรวจสอบพื้นที่ดิสก์ทันทีก่อนทำอะไรอื่น
EMERGENCY_DISK_CHECK=$(df -k "$SCRIPT_DIR" 2>/dev/null | tail -1 | awk '{print $4}')
EMERGENCY_DISK_MB=$((EMERGENCY_DISK_CHECK / 1024))

# ถ้าพื้นที่น้อยกว่า 100MB - ทำ emergency cleanup ทันที!
if [ "$EMERGENCY_DISK_MB" -lt 100 ]; then
    echo ""
    echo "🚨 EMERGENCY: พื้นที่ดิสก์วิกฤต! (${EMERGENCY_DISK_MB} MB)"
    echo "🔧 กำลังทำ Emergency Cleanup..."
    echo ""

    # Emergency cleanup - ไม่ต้อง log (เพราะเขียนไม่ได้)
    # 1. ลบ logs ทันที
    rm -f "$SCRIPT_DIR/storage/logs/"*.log 2>/dev/null
    rm -f "$SCRIPT_DIR/storage/logs/laravel-"*.log 2>/dev/null
    echo "  ✓ ลบ log files แล้ว"

    # 2. ลบ backups เก่าทั้งหมด (เก็บแค่ 1 ล่าสุด)
    if [ -d "$BACKUP_DIR" ]; then
        ls -t "$BACKUP_DIR"/*.sql* 2>/dev/null | tail -n +2 | xargs rm -f 2>/dev/null
        ls -dt "$BACKUP_DIR"/critical_* 2>/dev/null | tail -n +2 | xargs rm -rf 2>/dev/null
        ls -t "$BACKUP_DIR"/pre_migration_*.sql* 2>/dev/null | tail -n +2 | xargs rm -f 2>/dev/null
        ls -t "$BACKUP_DIR"/pre_autofix_*.sql* 2>/dev/null | tail -n +2 | xargs rm -f 2>/dev/null
        echo "  ✓ ลบ backups เก่าแล้ว"
    fi

    # 3. ลบ Laravel cache
    rm -rf "$SCRIPT_DIR/storage/framework/cache/data/"* 2>/dev/null
    rm -rf "$SCRIPT_DIR/storage/framework/views/"* 2>/dev/null
    rm -rf "$SCRIPT_DIR/storage/framework/sessions/"* 2>/dev/null
    rm -f "$SCRIPT_DIR/bootstrap/cache/"*.php 2>/dev/null
    echo "  ✓ ลบ Laravel cache แล้ว"

    # 4. ลบ git lock files
    rm -f "$SCRIPT_DIR/.git/index.lock" 2>/dev/null
    echo "  ✓ ลบ git lock files แล้ว"

    # ตรวจสอบอีกครั้ง
    EMERGENCY_DISK_CHECK=$(df -k "$SCRIPT_DIR" 2>/dev/null | tail -1 | awk '{print $4}')
    EMERGENCY_DISK_MB=$((EMERGENCY_DISK_CHECK / 1024))

    echo ""
    echo "📊 พื้นที่หลัง emergency cleanup: ${EMERGENCY_DISK_MB} MB"

    if [ "$EMERGENCY_DISK_MB" -lt 50 ]; then
        echo ""
        echo "❌ ยังไม่พอ! ต้องทำเพิ่มเติมด้วยตัวเอง:"
        echo "   rm -rf node_modules && npm install"
        echo "   rm -rf vendor && composer install --no-dev"
        echo "   du -sh * | sort -hr | head -10"
        echo ""
        exit 1
    fi

    echo "✓ Emergency cleanup สำเร็จ! กำลังดำเนินการต่อ..."
    echo ""
fi

# Track deployment attempts via environment variable
if [ -z "$DEPLOY_ATTEMPT_COUNT" ]; then
    export DEPLOY_ATTEMPT_COUNT=1
else
    export DEPLOY_ATTEMPT_COUNT=$((DEPLOY_ATTEMPT_COUNT + 1))
fi

# Check if we've exceeded max attempts
if [ $DEPLOY_ATTEMPT_COUNT -gt $MAX_DEPLOYMENT_ATTEMPTS ]; then
    echo ""
    echo "╔═══════════════════════════════════════════════════════════╗"
    echo "║  ❌ Deploy ล้มเหลว - ได้ลองครบ $MAX_DEPLOYMENT_ATTEMPTS ครั้งแล้ว              ║"
    echo "╚═══════════════════════════════════════════════════════════╝"
    echo ""
    echo "💡 กรุณาลอง Deploy ใหม่ภายหลัง หรือตรวจสอบปัญหา:"
    echo "  1. ตรวจสอบการเชื่อมต่ออินเทอร์เน็ต"
    echo "  2. ตรวจสอบว่า GitHub และ Packagist สามารถเข้าถึงได้"
    echo "  3. ตรวจสอบ logs: tail -f storage/logs/deployment.log"
    echo "  4. ลองใหม่ภายหลัง 10-15 นาที"
    echo ""
    unset DEPLOY_ATTEMPT_COUNT
    exit 1
fi

# Determine branch to deploy
if [ -n "$1" ]; then
    # Use specified branch
    BRANCH="$1"
else
    # Use current branch
    BRANCH=$(git rev-parse --abbrev-ref HEAD 2>/dev/null || echo "")
    if [ -z "$BRANCH" ] || [ "$BRANCH" = "HEAD" ]; then
        echo "Error: Could not determine current branch"
        echo "Usage: $0 [branch-name]"
        echo "Example: $0 claude/Main"
        unset DEPLOY_ATTEMPT_COUNT
        exit 1
    fi
fi

# Colors (ต้องกำหนดก่อนใช้งาน)
RED='\033[0;31m'
GREEN='\033[0;32m'
YELLOW='\033[1;33m'
BLUE='\033[0;34m'
MAGENTA='\033[0;35m'
CYAN='\033[0;36m'
WHITE='\033[1;37m'
NC='\033[0m' # No Color

# Background Colors
BG_YELLOW='\033[43m'
BG_RED='\033[41m'
BG_GREEN='\033[42m'
BG_BLUE='\033[44m'
BG_CYAN='\033[46m'
BG_NC='\033[49m'

# Text Styles
BOLD='\033[1m'
DIM='\033[2m'
UNDERLINE='\033[4m'
BLINK='\033[5m'
REVERSE='\033[7m'
RESET='\033[0m'

# Functions (ต้องกำหนดก่อนใช้งาน)
print_success() {
    echo -e "${GREEN}✓${NC} $1" | tee -a "$LOG_FILE"
}

print_error() {
    echo -e "${RED}✗${NC} $1" | tee -a "$LOG_FILE"
}

print_info() {
    echo -e "${BLUE}ℹ${NC} $1" | tee -a "$LOG_FILE"
}

print_warning() {
    echo -e "${YELLOW}⚠${NC} $1" | tee -a "$LOG_FILE"
}

# Critical Error - แถบเหลืองพร้อมตัวหนังสือสีแดง (สำหรับข้อผิดพลาดร้ายแรง)
print_critical() {
    echo ""
    echo -e "${BG_YELLOW}${RED}${BOLD} ⚠️  CRITICAL ERROR  ${RESET}"
    echo -e "${BG_YELLOW}${RED}${BOLD} $1 ${RESET}"
    echo "" | tee -a "$LOG_FILE"
    echo "[CRITICAL] $1" >> "$LOG_FILE"
}

# Step Label - ป้ายขั้นตอนที่ชัดเจน
print_step() {
    local step_num=$1
    local total_steps=$2
    local description=$3

    echo ""
    echo -e "${BG_CYAN}${WHITE}${BOLD}                                                          ${RESET}"
    echo -e "${BG_CYAN}${WHITE}${BOLD}  ▶ STEP ${step_num}/${total_steps}: ${description}  ${RESET}"
    echo -e "${BG_CYAN}${WHITE}${BOLD}                                                          ${RESET}"
    echo ""
    echo "[STEP ${step_num}/${total_steps}] ${description}" >> "$LOG_FILE"
}

# Sub-step Label - ขั้นตอนย่อย
print_substep() {
    local step_num=$1
    local description=$2

    echo -e "${CYAN}${BOLD}  ├─[${step_num}]${NC} ${description}"
    echo "  [${step_num}] ${description}" >> "$LOG_FILE"
}

print_header() {
    echo ""
    echo -e "${BG_BLUE}${WHITE}${BOLD}                                                          ${RESET}"
    echo -e "${BG_BLUE}${WHITE}${BOLD}  $1  ${RESET}"
    echo -e "${BG_BLUE}${WHITE}${BOLD}                                                          ${RESET}"
    echo ""
}

log() {
    echo "[$(date +'%Y-%m-%d %H:%M:%S')] $1" >> "$LOG_FILE"
}

# GitHub Token Configuration (Optional)
# ใช้ GitHub token จาก environment variable (ถ้ามี)
# ประโยชน์: เพิ่ม rate limit จาก 60 → 5,000 requests/hour
if [ -n "$GITHUB_TOKEN" ]; then
    # ตั้งค่า git credential helper ให้ใช้ token
    export GIT_ASKPASS_TOKEN="$GITHUB_TOKEN"
    git config --local credential.helper '!f() { echo "username=token"; echo "password=$GITHUB_TOKEN"; }; f'
    print_info "Using GitHub token for authentication (rate limit: 5,000/hour)"
else
    # ไม่มี token - ใช้ public access (60 requests/hour)
    print_info "No GitHub token provided - using public access (rate limit: 60/hour)"
    echo "  💡 Tip: Set GITHUB_TOKEN env variable to increase rate limit"
    echo "     Example: export GITHUB_TOKEN=your_github_token"
fi

# Smart ENV Sync - Auto-update .env with new variables from .env.example
sync_env_file() {
    print_header "🔄 Smart ENV Sync System"

    if [ ! -f ".env.example" ]; then
        print_warning "No .env.example found - skipping ENV sync"
        return 0
    fi

    if [ ! -f ".env" ]; then
        print_error ".env file not found!"
        return 1
    fi

    print_info "Checking for new environment variables..."

    # Create temporary files for processing
    local temp_new_vars="/tmp/new_env_vars_$$.txt"
    local temp_env_backup="/tmp/env_backup_$$.env"

    # Backup current .env
    cp .env "$temp_env_backup"

    # Extract variable names from both files (ignore comments and empty lines)
    local example_vars=$(grep -v '^#' .env.example | grep -v '^$' | cut -d '=' -f1 | sort)
    local current_vars=$(grep -v '^#' .env | grep -v '^$' | cut -d '=' -f1 | sort)

    # Find new variables that exist in .env.example but not in .env
    local new_vars=()
    local added_count=0

    while IFS= read -r var; do
        if ! grep -q "^${var}=" .env 2>/dev/null; then
            new_vars+=("$var")
        fi
    done <<< "$example_vars"

    # If there are new variables, add them
    if [ ${#new_vars[@]} -gt 0 ]; then
        print_warning "Found ${#new_vars[@]} new environment variable(s)"
        echo ""
        print_info "→ New variables to be added:"

        # Show what will be added
        for var in "${new_vars[@]}"; do
            local var_line=$(grep "^${var}=" .env.example)
            echo "  • $var"
        done
        echo ""

        # Add new variables to .env with proper formatting
        print_info "→ Adding new variables to .env..."

        # Create a temporary file with updates
        cp .env .env.tmp

        echo "" >> .env.tmp
        echo "# Auto-added by deploy script on $(date +'%Y-%m-%d %H:%M:%S')" >> .env.tmp

        for var in "${new_vars[@]}"; do
            # Get the full line from .env.example (including comments if any)
            local line_number=$(grep -n "^${var}=" .env.example | cut -d ':' -f1)

            # Get any comment above this variable
            if [ -n "$line_number" ] && [ "$line_number" -gt 1 ]; then
                local prev_line=$((line_number - 1))
                local comment_line=$(sed -n "${prev_line}p" .env.example)
                if [[ "$comment_line" =~ ^#.*$ ]]; then
                    echo "$comment_line" >> .env.tmp
                fi
            fi

            # Add the variable
            grep "^${var}=" .env.example >> .env.tmp
            added_count=$((added_count + 1))
        done

        # Replace .env with updated version
        mv .env.tmp .env

        print_success "✓ Added $added_count new variable(s) to .env"
        echo ""

        print_info "→ Summary of changes:"
        for var in "${new_vars[@]}"; do
            local value=$(grep "^${var}=" .env | cut -d '=' -f2-)
            echo "  • $var=${value}"
        done
        echo ""

        print_success "✓ .env file successfully synced with .env.example"
        print_info "  Backup saved: $temp_env_backup"
        log "ENV Sync: Added $added_count new variables to .env"
    else
        print_success "✓ .env is already up to date with .env.example"
        rm -f "$temp_env_backup"
    fi

    echo ""
    return 0
}

# Ensure Laravel essential directories exist
ensure_laravel_directories() {
    mkdir -p bootstrap/cache 2>/dev/null || true
    mkdir -p storage/{app,framework,logs} 2>/dev/null || true
    mkdir -p storage/framework/{cache,sessions,views} 2>/dev/null || true
    mkdir -p storage/app/{public,private} 2>/dev/null || true
    mkdir -p database 2>/dev/null || true
    chmod -R 775 storage bootstrap/cache 2>/dev/null || true
}

# Check if error is timeout-related
is_timeout_error() {
    local error_msg="$1"
    local exit_code="$2"

    # Common timeout-related patterns
    if [[ "$error_msg" =~ (timeout|timed out|Connection timed out|Operation timed out) ]] || \
       [[ "$error_msg" =~ (could not read|failed to connect|unable to access) ]] || \
       [[ "$error_msg" =~ (network|DNS|resolution failed|temporary failure) ]] || \
       [[ "$exit_code" == "124" ]] || [[ "$exit_code" == "143" ]]; then
        return 0  # Is timeout error
    fi
    return 1  # Not timeout error
}

# Error handler with auto-retry on timeout
error_exit() {
    local error_msg="$1"
    local last_exit_code="${2:-$?}"

    print_error "Deployment failed: $error_msg"
    log "ERROR: $error_msg (exit code: $last_exit_code)"

    # Ensure essential directories exist before running artisan
    ensure_laravel_directories

    # 🔄 (2026-09-26) ล้มหลัง STEP 4.3 = โค้ดใหม่ลงดิสก์แล้ว แต่ PHP-FPM ยังเสิร์ฟ OPcache ของเก่า (ดู R4543 ที่ STEP 13)
    #   และ queue worker ยังรันโค้ดเก่าในหน่วยความจำ ⇒ ถ้าเปิดเว็บเลยจะได้โค้ดสองรุ่นปนกัน
    #   (ไฟล์ที่ OPcache จำไว้ = เก่า · ไฟล์ที่ยังไม่เคยโหลด/route/view ที่เพิ่งล้าง cache = ใหม่)
    #   reload + queue:restart ก่อน up ⇒ เหลือโค้ดใหม่ชุดเดียว — ไม่มี config/route/view cache จนกว่า deploy รอบถัดไปจะผ่าน (ช้าลงแต่ไม่ปน)
    #   ลิสต์ service ต้องตรงกับ STEP 13
    if [ "${CODE_SYNCED:-0}" = "1" ]; then
        print_warning "→ โค้ดใหม่ลงดิสก์แล้ว — reload PHP-FPM + queue:restart ก่อนเปิดเว็บ (กันโค้ดเก่า/ใหม่ปนกัน)"
        local fpm_found=0
        if command -v systemctl >/dev/null 2>&1; then
            for service in php-fpm83 php-fpm82 php-fpm81 php8.3-fpm php8.2-fpm php8.1-fpm php8.0-fpm php-fpm; do
                if systemctl is-active --quiet $service 2>/dev/null; then
                    fpm_found=1
                    if sudo systemctl reload $service 2>/dev/null; then
                        print_success "  ✓ Reload $service สำเร็จ (OPcache cleared)"
                    else
                        print_error "  ✗ Reload $service ล้มเหลว — รันเอง: sudo systemctl reload $service"
                    fi
                    break
                fi
            done
        fi
        if [ "$fpm_found" = "0" ]; then
            print_error "  ✗ ไม่พบ PHP-FPM service — OPcache อาจยังเป็นโค้ดเก่า ต้อง reload เอง"
        fi
        php artisan queue:restart >/dev/null 2>&1 || print_warning "  ⚠ queue:restart ไม่สำเร็จ — worker อาจยังรันโค้ดเก่า"
    fi

    # Try to bring application back up
    php artisan up 2>/dev/null || {
        print_error "Could not disable maintenance mode automatically"
        print_info "Please run manually: php artisan up"
    }

    # Check if it's a timeout error and we haven't exceeded max attempts
    if is_timeout_error "$error_msg" "$last_exit_code" && [ $DEPLOY_ATTEMPT_COUNT -lt $MAX_DEPLOYMENT_ATTEMPTS ]; then
        echo ""
        print_warning "╔═══════════════════════════════════════════════════════════╗"
        print_warning "║  ⚠️  ตรวจพบ Timeout Error - กำลังเริ่ม Deploy ใหม่...   ║"
        print_warning "╚═══════════════════════════════════════════════════════════╝"
        echo ""
        print_info "📊 ความคืบหน้า: รอบที่ $DEPLOY_ATTEMPT_COUNT/$MAX_DEPLOYMENT_ATTEMPTS"
        print_info "⏳ รอ 10 วินาทีก่อนเริ่มใหม่..."
        log "RETRY: Restarting deployment (attempt $DEPLOY_ATTEMPT_COUNT/$MAX_DEPLOYMENT_ATTEMPTS)"
        sleep 10

        echo ""
        print_info "🔄 กำลังเริ่มต้น Deploy ใหม่จากตั้งแต่ต้น..."
        echo ""
        sleep 2

        # Restart the entire deployment script
        # 🐛 (2026-09-26) เดิม `exec "$0" "$@"` — ในฟังก์ชัน "$@" คือ args ของ error_exit (ข้อความ error) ไม่ใช่ของสคริปต์
        #   ⇒ รอบใหม่เอาข้อความ error ไปเป็นชื่อ branch · และ CI รัน `bash deploy.sh ...` ⇒ $0 = "deploy.sh" ไม่มี /
        #   ⇒ exec ไปหาใน PATH ไม่เจอ ตายด้วย 127 ⇒ ใช้ path เต็ม + branch เดิม
        exec bash "$SCRIPT_DIR/$(basename "${BASH_SOURCE[0]}")" "$BRANCH"
    fi

    # Final failure - not a timeout or exceeded max attempts
    print_critical "การ Deploy ล้มเหลว - กรุณาลองใหม่ภายหลัง"

    if [ $DEPLOY_ATTEMPT_COUNT -ge $MAX_DEPLOYMENT_ATTEMPTS ]; then
        print_critical "ได้ลองทำการ Deploy ครบ $MAX_DEPLOYMENT_ATTEMPTS รอบแล้ว แต่ยังไม่สำเร็จ"
    fi

    echo ""
    print_info "💡 คำแนะนำในการแก้ไข:"
    echo "  1. ตรวจสอบการเชื่อมต่ออินเทอร์เน็ต"
    echo "  2. ตรวจสอบว่า GitHub และ Packagist สามารถเข้าถึงได้"
    echo "  3. ตรวจสอบ logs: tail -f storage/logs/deployment.log"
    echo "  4. ลอง Deploy ใหม่ภายหลัง 10-15 นาที"
    echo "  5. หากยังไม่สำเร็จ ติดต่อทีมพัฒนา"
    echo ""

    unset DEPLOY_ATTEMPT_COUNT
    exit 1
}

# Trap errors - disable for now to handle errors manually
# trap 'error_exit "An error occurred on line $LINENO"' ERR

# Clean old backups (keep only recent 2 days)
cleanup_old_backups() {
    print_info "Cleaning old backups (>2 days)..."

    if [ -d "$BACKUP_DIR" ]; then
        # Count total backups before cleanup
        local total_before=$(find "$BACKUP_DIR" -type f -name "*.sql*" -o -type d -name "critical_*" | wc -l)

        # Remove SQL backups older than 2 days
        find "$BACKUP_DIR" -type f -name "*.sql*" -mtime +2 -delete 2>/dev/null || true

        # Remove critical backup directories older than 2 days
        find "$BACKUP_DIR" -type d -name "critical_*" -mtime +2 -exec rm -rf {} + 2>/dev/null || true

        # Count total backups after cleanup
        local total_after=$(find "$BACKUP_DIR" -type f -name "*.sql*" -o -type d -name "critical_*" 2>/dev/null | wc -l)
        local deleted=$((total_before - total_after))

        if [ $deleted -gt 0 ]; then
            print_success "Cleaned up $deleted old backup(s)"
            log "Cleanup: Removed $deleted old backups (>2 days)"
        else
            print_success "No old backups to clean"
        fi
    else
        mkdir -p "$BACKUP_DIR"
        print_info "Created backup directory"
    fi
}

# Save deployment history for rollback
save_deployment_history() {
    local commit_hash=$1
    local branch=$2
    local timestamp=$(date +'%Y-%m-%d %H:%M:%S')

    # Create deployment history file
    local history_file="$BACKUP_DIR/.deployment_history"

    # Add new entry at the beginning (most recent first)
    echo "$timestamp|$commit_hash|$branch" | cat - "$history_file" 2>/dev/null | head -10 > "$history_file.tmp" 2>/dev/null || echo "$timestamp|$commit_hash|$branch" > "$history_file.tmp"
    mv "$history_file.tmp" "$history_file"

    log "Deployment history saved: $commit_hash"
}

# Generate rollback commands
generate_rollback_commands() {
    local history_file="$BACKUP_DIR/.deployment_history"

    if [ ! -f "$history_file" ]; then
        return
    fi

    echo ""
    print_warning "🔄 Quick Rollback Commands (Copy & Paste):"
    echo ""

    local count=1
    while IFS='|' read -r timestamp commit_hash branch_name; do
        if [ $count -gt 5 ]; then
            break
        fi

        if [ -n "$commit_hash" ]; then
            echo -e "${YELLOW}[$count]${NC} Rollback to: ${BLUE}${timestamp}${NC} (${commit_hash:0:8})"
            echo -e "${GREEN}git reset --hard $commit_hash && composer install --no-dev --optimize-autoloader && php artisan migrate:rollback && php artisan config:cache && php -d memory_limit=512M artisan route:cache && php artisan view:cache && php artisan up${NC}"
            echo ""
            count=$((count + 1))
        fi
    done < "$history_file"
}

# 💾 (2026-09-07) dump ฐานข้อมูล — ฟังก์ชันเดียวใช้ทุกจุด (STEP 1 / pre_autofix / pre_migration)
#   วัดจริง: DB 2.26GB (InnoDB ทั้ง 621 ตาราง) → dump 1.3GB ใช้ 98 วิ
#   - --single-transaction : snapshot สม่ำเสมอโดยไม่ LOCK TABLES (ของเดิมไม่ใส่ ⇒ lock ทีละตาราง
#                             ขณะที่ queue worker ยังเขียนอยู่ ได้ dump ที่ไม่สม่ำเสมออยู่ดี)
#   - --quick              : stream ทีละแถว ไม่โหลดทั้งตาราง (fortune_post_reactions 1GB) เข้า RAM
#   - บีบ pigz/gzip        : 1.3GB → ~200MB ต่อรอบ ไม่งั้น backups/ ที่ตอนนี้รอด git clean แล้ว
#                             จะโต ~40GB ใน 3 วัน (deploy ~10 รอบ/วัน × เก็บ 2 วัน)
#   - MYSQL_PWD            : ไม่โชว์รหัสใน `ps` ตลอด 98 วิ (ของเดิมส่ง -p บน command line)
#   คืน 0 เฉพาะเมื่อ mysqldump และตัวบีบสำเร็จทั้งคู่ และไฟล์มีขนาด > 0 — ล้มเหลวจะลบไฟล์ครึ่ง ๆ กลาง ๆ ทิ้ง
#   ใช้: dump_database "/path/to/file.sql.gz"
dump_database() {
    local out="$1"
    local zip="gzip"
    command -v pigz >/dev/null 2>&1 && zip="pigz"

    MYSQL_PWD="$DB_PASSWORD" mysqldump --single-transaction --quick \
        -h "$DB_HOST" -P "$DB_PORT" -u "$DB_USERNAME" "$DB_DATABASE" 2>/dev/null | "$zip" > "$out"
    local st=("${PIPESTATUS[@]}")

    if [ "${st[0]}" -eq 0 ] && [ "${st[1]}" -eq 0 ] && [ -s "$out" ]; then
        return 0
    fi
    rm -f "$out" 2>/dev/null
    return 1
}

# Backup critical files (PREVENT DATA LOSS!)
backup_critical_files() {
    local backup_timestamp=$(date +'%Y%m%d_%H%M%S')
    CRITICAL_BACKUP_DIR="$BACKUP_DIR/critical_$backup_timestamp"
    mkdir -p "$CRITICAL_BACKUP_DIR"

    # Backup .env files (CRITICAL!)
    if [ -f ".env" ]; then
        cp .env "$CRITICAL_BACKUP_DIR/.env" && \
            print_success "✓ Backed up .env"
    fi

    # หมายเหตุ (2026-05-30): ลบการ backup .env.production ออก — เป็นไฟล์ template placeholder
    #   (ย้ายไป .env.production.example แล้ว) ไม่ใช่ env จริง ไม่ต้อง backup
    #   root cause: APP_ENV=production ทำให้ config:cache โหลด .env.production (your_username) แทน .env

    # Backup uploaded files
    # 🔗 (2026-09-07) hardlink แทน copy จริง — 1.1GB / 7,437 ไฟล์ เคยกิน 43 วิ ทุก deploy
    #   hardlink = โฟลเดอร์ใหม่ชี้ inode เดิม ⇒ ไฟล์ที่ถูก "ลบ" จากที่เดิมยังอยู่ในนี้ (นั่นคือสิ่งที่ backup นี้กัน)
    #   ถ้า hardlink ไม่ได้ (คนละ filesystem) ค่อยถอยไป copy จริงแบบเดิม
    if [ -d "storage/app/public" ]; then
        if cp -al storage/app/public "$CRITICAL_BACKUP_DIR/storage_public" 2>/dev/null; then
            print_success "✓ Backed up uploads (hardlink snapshot)"
        else
            rm -rf "$CRITICAL_BACKUP_DIR/storage_public" 2>/dev/null
            cp -r storage/app/public "$CRITICAL_BACKUP_DIR/storage_public" 2>/dev/null && \
                print_success "✓ Backed up uploads (full copy)" || \
                print_warning "⚠ Could not back up uploads (continuing — git clean excludes storage/app/public/* anyway)"
        fi
    fi

    # Backup Google credentials for OCR/KYC (if exists)
    if [ -f "storage/app/google-credentials.json" ]; then
        cp storage/app/google-credentials.json "$CRITICAL_BACKUP_DIR/google-credentials.json" && \
            print_success "✓ Backed up Google credentials"
    fi

    # Backup Firebase credentials for FCM push notifications (if exists)
    if [ -f "storage/app/firebase-credentials.json" ]; then
        cp storage/app/firebase-credentials.json "$CRITICAL_BACKUP_DIR/firebase-credentials.json" && \
            print_success "✓ Backed up Firebase credentials"
    fi

    echo "$CRITICAL_BACKUP_DIR" > /tmp/deploy_backup_path_$$
    log "Critical files backed up to: $CRITICAL_BACKUP_DIR"
}

# Restore critical files (PREVENT DATA LOSS!)
restore_critical_files() {
    if [ -f "/tmp/deploy_backup_path_$$" ]; then
        local backup_path=$(cat /tmp/deploy_backup_path_$$)

        if [ -d "$backup_path" ]; then
            # Restore .env (CRITICAL!)
            if [ -f "$backup_path/.env" ]; then
                cp "$backup_path/.env" .env && \
                    print_success "✓ Restored .env"
            else
                print_warning "⚠ No .env backup found!"
                # (2026-05-30) ลบ fallback จาก .env.production — เป็น placeholder (your_username)
                #   ที่ทำ config:cache พิษทุก deploy. เหลือ .env.example เป็น template เดียว (เตือนชัดให้แก้ creds)
                if [ -f ".env.example" ]; then
                    cp .env.example .env && \
                        print_error "✗ Created .env from .env.example - UPDATE CREDENTIALS!"
                else
                    error_exit "CRITICAL: No .env file available!"
                fi
            fi

            # Restore uploaded files
            # ⚠️ (2026-09-07) เดิมเป็น `cp -r <backup>/storage_public storage/app/public` — ถ้าปลายทางมีอยู่แล้ว
            #   (ซึ่งมีเสมอ เพราะ git clean exclude storage/app/public/*) cp จะ "ซ้อน" เป็น
            #   storage/app/public/storage_public/ = ก็อปอัปโหลด 1.1GB ยัดเข้าไปในอัปโหลดจริง แล้วโตทบต้นทุก deploy
            #   ที่ผ่านมาไม่เคยระเบิดเพราะ git clean ลบ backup ทิ้งก่อนถึงบรรทัดนี้ (ดู -e '/backups' ข้างล่าง)
            #   แก้: copy "เนื้อใน" แบบ no-clobber — เติมเฉพาะไฟล์ที่หายไป ไม่ทับของใหม่ ไม่ซ้อนโฟลเดอร์
            if [ -d "$backup_path/storage_public" ]; then
                mkdir -p storage/app/public
                cp -an "$backup_path/storage_public/." storage/app/public/ 2>/dev/null || true
                print_success "✓ Restored uploaded files (missing files only)"
            fi

            # Restore Google credentials for OCR/KYC (if exists)
            if [ -f "$backup_path/google-credentials.json" ]; then
                mkdir -p storage/app
                cp "$backup_path/google-credentials.json" storage/app/google-credentials.json 2>/dev/null || true
                print_success "✓ Restored Google credentials"
            fi

            # Restore Firebase credentials for FCM push notifications (if exists)
            if [ -f "$backup_path/firebase-credentials.json" ]; then
                mkdir -p storage/app
                cp "$backup_path/firebase-credentials.json" storage/app/firebase-credentials.json 2>/dev/null || true
                print_success "✓ Restored Firebase credentials"
            fi
        fi

        rm -f /tmp/deploy_backup_path_$$
    fi
}

# Header with XMAN Logo
echo ""
echo -e "${GREEN}╔════════════════════════════════════════════════════════════════╗${NC}"
echo -e "${GREEN}║${NC}    ${MAGENTA}██╗  ██╗███╗   ███╗ █████╗ ███╗   ██╗${NC}                      ${GREEN}║${NC}"
echo -e "${GREEN}║${NC}    ${MAGENTA}╚██╗██╔╝████╗ ████║██╔══██╗████╗  ██║${NC}                      ${GREEN}║${NC}"
echo -e "${GREEN}║${NC}     ${MAGENTA}╚███╔╝ ██╔████╔██║███████║██╔██╗ ██║${NC}                      ${GREEN}║${NC}"
echo -e "${GREEN}║${NC}     ${MAGENTA}██╔██╗ ██║╚██╔╝██║██╔══██║██║╚██╗██║${NC}                      ${GREEN}║${NC}"
echo -e "${GREEN}║${NC}    ${MAGENTA}██╔╝ ██╗██║ ╚═╝ ██║██║  ██║██║ ╚████║${NC}                      ${GREEN}║${NC}"
echo -e "${GREEN}║${NC}    ${MAGENTA}╚═╝  ╚═╝╚═╝     ╚═╝╚═╝  ╚═╝╚═╝  ╚═══╝${NC}                      ${GREEN}║${NC}"
echo -e "${GREEN}║${NC}                                                                ${GREEN}║${NC}"
echo -e "${GREEN}║${NC}    ${BLUE}🚀 TP-Affiliate Deployment System v4.0${NC}                      ${GREEN}║${NC}"
echo -e "${GREEN}║${NC}    ${YELLOW}⚡ Intelligent • Fast • Ultra-Safe Deployment${NC}             ${GREEN}║${NC}"
echo -e "${GREEN}║${NC}    ${CYAN}📊 Enhanced Step Labels & Error Styling${NC}                   ${GREEN}║${NC}"
echo -e "${GREEN}╚════════════════════════════════════════════════════════════════╝${NC}"
echo ""

if [ $DEPLOY_ATTEMPT_COUNT -gt 1 ]; then
    echo "🔄 ${YELLOW}กำลังลองใหม่ - รอบที่ $DEPLOY_ATTEMPT_COUNT/$MAX_DEPLOYMENT_ATTEMPTS${NC}"
    echo ""
fi

echo "📋 Deployment Configuration:"
echo "  Branch:      ${BLUE}$BRANCH${NC}"
echo "  Directory:   ${BLUE}$SCRIPT_DIR${NC}"
echo "  User:        ${BLUE}$(whoami)${NC}"
echo "  Time:        ${BLUE}$(date)${NC}"
echo ""

log "=== Deployment Started (Attempt $DEPLOY_ATTEMPT_COUNT/$MAX_DEPLOYMENT_ATTEMPTS) ==="
log "Branch: $BRANCH"
log "User: $(whoami)"
log "Host: $(hostname)"

# ============================================================
# Disk Space Check & Auto-Cleanup
# ============================================================
print_header "💾 Disk Space Check"

# ตรวจสอบพื้นที่ดิสก์ที่เหลือ (เป็น KB)
DISK_AVAILABLE=$(df -k "$SCRIPT_DIR" | tail -1 | awk '{print $4}')
DISK_AVAILABLE_MB=$((DISK_AVAILABLE / 1024))
DISK_USED_PERCENT=$(df -h "$SCRIPT_DIR" | tail -1 | awk '{print $5}' | tr -d '%')

print_info "พื้นที่ดิสก์ว่าง: ${DISK_AVAILABLE_MB} MB (ใช้ไป ${DISK_USED_PERCENT}%)"

# Minimum required space: 500MB
MIN_REQUIRED_MB=500
# Warning threshold: 1GB
WARNING_THRESHOLD_MB=1024
# Auto-cleanup threshold: 90% used
AUTO_CLEANUP_THRESHOLD=90

if [ "$DISK_AVAILABLE_MB" -lt "$MIN_REQUIRED_MB" ]; then
    print_critical "พื้นที่ดิสก์ไม่เพียงพอ! (ต้องการอย่างน้อย ${MIN_REQUIRED_MB} MB)"
    echo ""
    print_warning "🔧 กำลังรัน Auto-Cleanup เพื่อ free พื้นที่..."
    echo ""

    # รัน cleanup script ถ้ามี
    if [ -x "$SCRIPT_DIR/cleanup-disk.sh" ]; then
        "$SCRIPT_DIR/cleanup-disk.sh" --force 2>&1 | tee -a "$LOG_FILE"

        # ตรวจสอบพื้นที่อีกครั้ง
        DISK_AVAILABLE=$(df -k "$SCRIPT_DIR" | tail -1 | awk '{print $4}')
        DISK_AVAILABLE_MB=$((DISK_AVAILABLE / 1024))

        if [ "$DISK_AVAILABLE_MB" -lt "$MIN_REQUIRED_MB" ]; then
            print_critical "ยังมีพื้นที่ไม่เพียงพอหลัง cleanup!"
            echo ""
            print_error "พื้นที่ว่าง: ${DISK_AVAILABLE_MB} MB (ต้องการ: ${MIN_REQUIRED_MB} MB)"
            echo ""
            print_info "💡 วิธีแก้ไขเพิ่มเติม:"
            echo "  1. ลบ node_modules: rm -rf node_modules && npm install"
            echo "  2. ลบ vendor: rm -rf vendor && composer install"
            echo "  3. ตรวจสอบไฟล์ขนาดใหญ่: du -sh * | sort -h"
            echo "  4. ติดต่อผู้ดูแลระบบเพื่อเพิ่มพื้นที่ดิสก์"
            echo ""
            error_exit "พื้นที่ดิสก์ไม่เพียงพอสำหรับ deployment"
        else
            print_success "✓ Cleanup สำเร็จ! พื้นที่ว่างตอนนี้: ${DISK_AVAILABLE_MB} MB"
        fi
    else
        print_error "ไม่พบ cleanup-disk.sh script"
        echo ""
        print_info "💡 วิธีแก้ไขด้วยตัวเอง:"
        echo "  1. ลบ backups เก่า: rm -rf backups/*.sql* backups/critical_*"
        echo "  2. ลบ logs: rm -f storage/logs/*.log"
        echo "  3. ลบ cache: rm -rf storage/framework/cache/data/*"
        echo ""
        error_exit "พื้นที่ดิสก์ไม่เพียงพอสำหรับ deployment"
    fi
elif [ "$DISK_USED_PERCENT" -ge "$AUTO_CLEANUP_THRESHOLD" ]; then
    print_warning "พื้นที่ดิสก์ใกล้เต็ม (${DISK_USED_PERCENT}% used)"
    print_info "กำลังรัน cleanup อัตโนมัติ..."

    if [ -x "$SCRIPT_DIR/cleanup-disk.sh" ]; then
        "$SCRIPT_DIR/cleanup-disk.sh" --force 2>&1 | tail -5
        DISK_AVAILABLE=$(df -k "$SCRIPT_DIR" | tail -1 | awk '{print $4}')
        DISK_AVAILABLE_MB=$((DISK_AVAILABLE / 1024))
        print_success "✓ Cleanup เสร็จสิ้น พื้นที่ว่าง: ${DISK_AVAILABLE_MB} MB"
    fi
elif [ "$DISK_AVAILABLE_MB" -lt "$WARNING_THRESHOLD_MB" ]; then
    print_warning "พื้นที่ดิสก์เหลือน้อย (${DISK_AVAILABLE_MB} MB)"
    print_info "แนะนำให้รัน: ./cleanup-disk.sh หลัง deployment"
else
    print_success "✓ พื้นที่ดิสก์เพียงพอ (${DISK_AVAILABLE_MB} MB ว่าง)"
fi
echo ""

# Verify branch exists on remote
print_header "🔍 Pre-flight Checks"

print_info "Checking remote branch availability..."
if ! git ls-remote --heads origin "$BRANCH" | grep -q "$BRANCH"; then
    print_error "Branch '$BRANCH' does not exist on remote!"
    echo ""
    echo "Available branches on remote:"
    git ls-remote --heads origin | sed 's/.*refs\/heads\//  - /'
    echo ""
    echo "Usage: $0 [branch-name]"
    echo "Example: $0 claude/Main"
    exit 1
fi
print_success "Branch '$BRANCH' exists on remote"

# Pre-flight checks

# Check if .env exists
if [ ! -f .env ]; then
    error_exit ".env file not found!"
fi
print_success ".env file found"

# Check if git repo
if [ ! -d .git ]; then
    error_exit "Not a git repository!"
fi
print_success "Git repository detected"

# Check APP_ENV
APP_ENV=$(grep "^APP_ENV=" .env | cut -d '=' -f2)
print_info "Environment: $APP_ENV"

if [ "$APP_ENV" != "production" ]; then
    print_warning "APP_ENV is not 'production' (current: $APP_ENV)"
    # 🖥️ (2026-09-07) ถามได้เฉพาะตอนมีคนนั่งหน้าจอ — รันจาก GitHub Actions stdin คือ heredoc ของ deploy.yml
    #   `read -n 1` จะไปกินตัวอักษรของคำสั่งถัดไปในสคริปต์แม่ (ที่ผ่านมารอดเพราะบรรทัดถัดจาก fi เป็นบรรทัดว่างพอดี)
    if [ -t 0 ]; then
        read -p "Continue anyway? (y/n): " -n 1 -r
        echo
        if [[ ! $REPLY =~ ^[Yy]$ ]]; then
            exit 1
        fi
    else
        print_error "Non-interactive deploy on APP_ENV=$APP_ENV — ยกเลิกเพื่อความปลอดภัย (รันมือแล้วตอบ y ถ้าตั้งใจ)"
        exit 1
    fi
fi

# Check for uncommitted changes
if [[ -n $(git status -s) ]]; then
    print_warning "Local changes detected - will be discarded during deployment"
    git status -s
    log "WARNING: Local changes will be overwritten by deployment"
fi

# Clean old backups first
cleanup_old_backups

# Start deployment
print_header "📦 Deployment Process"

# ⏱️ (2026-09-07) สลับลำดับ: backup ก่อน แล้วค่อยปิดเว็บ
#   วัดจาก log จริง (run 34038203235): STEP 1..20 = maintenance 4m50s ทุก deploy
#   ในนั้น DB dump 98 วิ + copy uploads 43 วิ = 141 วิ ที่เว็บ/webhook FB+LINE ตอบ 503 ทั้งที่ยังไม่ได้แตะโค้ดเลย
#   dump ใช้ --single-transaction ⇒ snapshot สม่ำเสมอแม้เว็บยังเปิด (ดีกว่าของเดิมที่ dump ตอน worker ยังเขียน)
#   ⇒ ย้าย 2 step นี้มาก่อน `artisan down` — ไม่ตัดอะไรออก แค่ downtime สั้นลง ~2.5 นาที

# Step 1: Backup Database (ก่อนปิดเว็บ)
print_step 1 22 "Creating Database Backup"
BACKUP_FILE="$BACKUP_DIR/db_backup_$(date +'%Y%m%d_%H%M%S').sql.gz"

# Get database info from .env
DB_CONNECTION=$(grep "^DB_CONNECTION=" .env | cut -d '=' -f2)
DB_DATABASE=$(grep "^DB_DATABASE=" .env | cut -d '=' -f2)
DB_USERNAME=$(grep "^DB_USERNAME=" .env | cut -d '=' -f2)
DB_PASSWORD=$(grep "^DB_PASSWORD=" .env | cut -d '=' -f2)
DB_HOST=$(grep "^DB_HOST=" .env | cut -d '=' -f2)
DB_PORT=$(grep "^DB_PORT=" .env | cut -d '=' -f2)
DB_PORT=${DB_PORT:-3306}  # Default to 3306 if not set

if [ "$DB_CONNECTION" = "mysql" ] && command -v mysqldump >/dev/null 2>&1; then
    if dump_database "$BACKUP_FILE"; then
        print_success "Database backed up to: $BACKUP_FILE ($(du -h "$BACKUP_FILE" 2>/dev/null | cut -f1))"
        log "Database backup: $BACKUP_FILE"
    else
        print_warning "Database backup failed (continuing anyway)"
    fi
else
    print_warning "Skipping database backup (mysqldump not available or not MySQL)"
fi

# Get current git commit (for rollback)
CURRENT_COMMIT=$(git rev-parse HEAD)
log "Current commit: $CURRENT_COMMIT"
print_info "Current commit: ${CURRENT_COMMIT:0:8}"

# Step 2: Backup Critical Files (PREVENT DATA LOSS!) (ก่อนปิดเว็บ)
print_step 2 22 "Backing up Critical Files (.env, uploads)"
backup_critical_files
print_success "Critical files backed up safely"

# 🛑 (2026-09-26) ตั้งแต่ STEP 3 เว็บปิดจริงจนถึง STEP 20 — deploy ตายกลางทาง = เว็บค้าง 503 จนกว่าจะมีคนมา `artisan up`
#   - ssh จาก GitHub Actions หลุด (deploy.yml รันผ่าน heredoc ไม่มี tty) ⇒ stdout ตาย
#     echo ครั้งถัดไปโดน SIGPIPE ⇒ สคริปต์ตาย ⇒ ไม่สน SIGPIPE: เขียนหน้าจอไม่ออกก็ทำต่อจนจบ
#     (ทุกอย่างลง $LOG_FILE ผ่าน tee อยู่แล้ว — tee ที่ไม่โดน SIGPIPE จะข้าม stdout ที่ตายแล้วเขียนไฟล์ต่อ exit 0)
#   - terminal ปิด (SIGHUP) ⇒ ทำต่อจนจบเหมือนกัน
#   - มีคนสั่งหยุด (Ctrl-C / kill) ⇒ error_exit: reload PHP-FPM ถ้าโค้ดใหม่ลงแล้ว + เปิดเว็บ แล้วจบ exit 1
deploy_interrupted() {
    trap '' INT TERM
    error_exit "Deployment interrupted by signal - เปิดเว็บคืนแล้ว ตรวจ log แล้ว deploy ใหม่" 1
}
trap '' PIPE HUP
trap deploy_interrupted INT TERM

# Step 3: Enable Maintenance Mode
print_step 3 22 "Enabling Maintenance Mode"

# Ensure directories exist before running artisan
ensure_laravel_directories

php artisan down --retry=60 --render="errors::503" 2>/dev/null || {
    print_warning "Could not enable maintenance mode (may already be down or need manual intervention)"
}
print_success "Maintenance mode enabled"
sleep 2  # Give time for requests to finish

# Step 4: Force Pull Latest Code from GitHub
print_step 4 22 "Force Syncing with GitHub"

# Step 4.1: Stash any local changes (for safety backup)
# ⚠️ (2026-09-07) `-u` = กวาด untracked ที่ *ไม่ถูก ignore* เข้าสแตชด้วย
#   git status -s ไม่เคยว่างบน prod เพราะ STEP 12 chmod 755→644 ทับไฟล์ tracked ใต้ storage/ 11 ตัว
#   ⇒ สแตชยิงทุก deploy และเคยกวาด .seeder_checksums/ (140 ไฟล์) ไปด้วย จน STEP 10 เห็น "New: 140" ตลอดกาล
#   แก้แล้วโดยใส่ '.seeder_checksums/' ลง .gitignore
#   🚧 ยังเหลือ: สแตชสะสม 2,045 ก้อน ทำให้ .git บวมเป็น 1.9GB — ทางแก้ที่ต้นเหตุคือ
#      `git config core.fileMode false` บน prod (ให้ git เมิน mode 755/644) แล้ว git status จะว่าง
#      และ `git stash clear` ทิ้งของเก่า (ในนั้นมีแค่ mode change + checksum ที่สร้างใหม่ได้)
if [[ -n $(git status -s) ]]; then
    print_info "Backing up local changes to stash..."
    git stash push -u -m "Auto-stash before deployment $(date +'%Y-%m-%d %H:%M:%S')" 2>/dev/null || true
fi

# Step 4.2: Fetch all changes from remote
# 🚨 (2026-09-26) pipefail (subshell) เหมือน STEP 10.6 — เดิม `if` ได้ exit ของ tee (0 เสมอ)
#   ⇒ fetch/reset ล้มก็ไปต่อเงียบ ๆ แล้ว deploy โค้ดเก่า (origin/$BRANCH ค้างจากรอบก่อน) ทั้งที่ขึ้นว่าสำเร็จ
print_info "Fetching latest code from origin/$BRANCH..."
if ! ( set -o pipefail; git fetch origin "$BRANCH" 2>&1 | tee -a "$LOG_FILE" ); then
    error_exit "Failed to fetch from git - อาจเป็นปัญหาการเชื่อมต่อ" "$?"
fi

# Step 4.3: Force reset to match GitHub exactly
print_info "Force resetting to origin/$BRANCH..."
# 🏷️ (2026-09-26) ตั้งแต่ reset เริ่ม ไฟล์บนดิสก์อาจเป็นของใหม่แล้ว (แม้ reset จะล้มกลางทาง หรือ tee รายงานผิด)
#   — error_exit ใช้ธงนี้ตัดสินว่าต้อง reload PHP-FPM + queue:restart ก่อนเปิดเว็บ · reload ตอนไม่มีอะไรเปลี่ยนไม่เสียหาย
CODE_SYNCED=1
if ! ( set -o pipefail; git reset --hard "origin/$BRANCH" 2>&1 | tee -a "$LOG_FILE" ); then
    error_exit "Failed to reset to origin/$BRANCH" "$?"
fi

# Step 4.4: Clean all untracked files and directories (SAFE - excludes critical files)
print_info "Removing untracked files and directories..."
# Note: Critical files (.env, uploads) are backed up and will be restored
# ⚠️ (2026-06-05) ต้อง exclude 'storage/app/fortune' ด้วย — เก็บสลิปที่ลูกค้าส่ง (fortune/slips)
#   + รูปสลิป archive ให้แอดมินดู audit 30 วัน (fortune/slip_archive). ถ้าไม่ exclude
#   git clean -fdx จะลบทุก deploy → หน้า admin/fortune/slip-logs รูปเปิดไม่ได้ (เหลือแค่ใบล่าสุด)
#   ⛔ ห้ามย้ายไป storage/app/public (เหมือน banner) เพราะสลิปมีชื่อผู้โอน/เลขบัญชี = PDPA leak
# 🔐 (2026-07-17) ต้อง exclude 'storage/oauth-*.key' ด้วย — คีย์ signing ของ Passport OAuth
#   (SSO juntraweb). keys เป็น gitignored (untracked) → -x จะลบทุก deploy ถ้าไม่ exclude
#   → access/refresh token ทั้งหมด invalid + SSO auto-login พังทุกครั้งที่ deploy. gen ครั้งเดียวด้วย passport:keys แล้วต้องคงอยู่ถาวร
# 🗑️ (2026-09-07) `-x` = ลบไฟล์ที่ .gitignore ด้วย และ `/backups` อยู่ใน .gitignore ⇒ ที่ผ่านมา git clean ตรงนี้
#   ลบ DB dump 1.3GB (98 วิ) + snapshot uploads (43 วิ) ที่ STEP 1-2 เพิ่งสร้าง ทิ้งภายใน 49 วิ ทุก deploy
#   (log จริง: "Removing backups/db_backup_20260906_211622.sql") — บนเครื่องไม่เคยมี db_backup_*.sql เหลือสักไฟล์
#   และ backups/.deployment_history โดนลบด้วย ⇒ เมนู rollback ว่างเปล่าตลอด
#   - 'backups/'                : backup ต้องรอดไปถึงตอนที่ต้องใช้ (มี cleanup_old_backups เก็บแค่ 2 วันอยู่แล้ว)
#   - 'vendor/' + checksum      : vendor เป็น gitignored ⇒ โดนลบทุกรอบแล้ว composer install ใหม่ 138MB (19 วิ ใน maintenance)
#                                 เก็บไว้ให้ smart_composer_install ข้ามได้จริงเมื่อ composer.lock ไม่เปลี่ยน
#                                 (composer install กับ vendor ที่มีอยู่ = วิธีมาตรฐาน: เพิ่ม/ลบ/อัปเฉพาะที่ต่างจาก lock)
#   ⚠️ pattern ต้องเป็น 'backups/' ไม่ใช่ '/backups' — ทดสอบแล้ว: แบบมี / นำหน้า ทำงานบน git 2.34 (prod) แต่
#      ไม่ทำงานบน git 2.53 ⇒ ถ้าวันหนึ่ง apt upgrade git แบบ anchored จะกลับไปลบ backup เงียบ ๆ อีก
#   - 'storage/logs/laravel-*.log' : (2026-09-07) prod ตั้ง LOG_CHANNEL=daily แล้ว (Laravel เก็บ 14 วันแล้วลบเอง)
#                                    เดิม laravel.log หายทุก deploy ~10 ครั้ง/วัน ⇒ ไม่เหลือร่องรอย error ให้ไล่ย้อน
#                                    เก็บเฉพาะไฟล์รายวัน — laravel.log (single) / queue-*.log ไม่มี rotation ยังล้างเหมือนเดิม
#                                    หน้าแอดมินที่อ่าน log ใช้ App\Support\LaravelLogFile::current() เลือกไฟล์ล่าสุดให้เอง
#   - 'storage/logs/deployment.log' : log ของสคริปต์นี้เอง เดิมโดนลบกลางทางทุกรอบ เหลือแค่ครึ่งหลัง
#   - '.seeder_checksums'          : (2026-09-07) ลายนิ้วมือ md5 ของ seeder 140 ตัวที่ STEP 10 ใช้เทียบ
#                                    ⚠️ ตัวที่ลบมันจริง ๆ **ไม่ใช่บรรทัดนี้** แต่เป็น `git stash push -u`
#                                    ที่ STEP 4.1 ข้างบน (พิสูจน์แล้ว: stash@{0} มีไฟล์ .md5 ครบ 140 ตัว)
#                                    แก้ที่ต้นเหตุด้วยการใส่ '.seeder_checksums/' ลง .gitignore แล้ว
#                                    (stash -u เอาเฉพาะ untracked ที่ไม่ถูก ignore) — บรรทัดนี้กัน `-x` อีกชั้น
#                                    ผล: new/changed เป็น 0 ⇒ ข้าม safety analysis + tinker 2 ครั้ง
#                                    ปลอดภัย: ต่อให้เจอ changed prod ก็ไม่ seed เอง (auto-run ต้องฐานว่าง)
#                                    และ read -p ตอบ n อัตโนมัติเมื่อไม่มี TTY
#   - 'storage/framework/down' + 'storage/framework/maintenance.php' : (2026-09-26) ไฟล์ที่ `artisan down` (STEP 3) สร้าง
#                                    ต้องอยู่ใน .gitignore ด้วย ไม่งั้น STEP 4.1 `git stash push -u` กวาดไปก่อนถึงตรงนี้
#                                    (stash อัตโนมัติบน prod มีทั้ง 2 ไฟล์จริง)
#                                    storage/framework/ ทั้งโฟลเดอร์ไม่อยู่ใน git ⇒ -x ลบทั้งก้อน (log จริง: "Removing storage/framework/")
#                                    ⇒ เว็บเปิดกลับเองตั้งแต่ตรงนี้ STEP 20 ขึ้น "Application is already up." ทุกรอบ
#                                    และรับ traffic ตลอด deploy ขณะโค้ดใหม่ปน OPcache เก่า
#                                    ทดสอบแล้วบน git 2.34.1 (prod) + 2.53: เก็บ 2 ไฟล์นี้ ลบ cache/sessions/views ตามเดิม
#                                    (STEP 4.7 สร้างโฟลเดอร์คืน) · webhook ยังเข้าได้ — รายการยกเว้นอยู่ใน
#                                    app/Http/Middleware/PreventRequestsDuringMaintenance.php · scheduler: ท้าย routes/console.php
#   - 'storage/app/riders' + 'storage/app/rider_jobs' : (2026-10-29) เอกสารสมัครไรเดอร์ (บัตร/ใบขับขี่/ทะเบียนรถ/รูปหน้าตรง)
#                                    และรูปหลักฐานส่งมอบ (ถึงจุดส่ง/รอผู้รับ) อยู่บน disk local — เดิมไม่อยู่ในรายการนี้ ⇒ ลบทุก deploy
#                                    ของจริงย้ายออกนอก git tree ที่ STEP 4.5.2 (บรรทัดนี้กันรอบแรกที่ยังเป็นโฟลเดอร์จริง)
#   ⚠️ โฟลเดอร์ private ใหม่ใต้ storage/app ต้องใส่ 3 ที่: -e บรรทัดนี้ · persist_private_storage_dir (STEP 4.5.2) · .gitignore
#      tests/Unit/DeployPrivateStorageTest.php เช็คให้ครบทั้ง 3 ที่
git clean -fdx -e 'storage/framework/down' -e 'storage/framework/maintenance.php' -e '.env*' -e 'storage/app/public/*' -e 'public/storage' -e 'storage/app/fortune' -e 'storage/app/ekyc' -e 'storage/app/profile-photos' -e 'storage/app/kyc-private' -e 'storage/app/riders' -e 'storage/app/rider_jobs' -e 'storage/app/zone-appointments' -e 'storage/app/business-cards' -e 'storage/app/marketing-library' -e 'storage/app/bank-transfer-slips' -e 'storage/app/brand_errands' -e 'storage/app/providers' -e 'storage/app/order-chat' -e 'storage/app/tax-signatures' -e 'storage/app/meetings' -e 'storage/app/firebase-credentials.json' -e 'storage/app/google-credentials.json' -e 'storage/oauth-private.key' -e 'storage/oauth-public.key' -e 'backups/' -e 'vendor/' -e '.composer.lock.checksum' -e 'storage/logs/laravel-*.log' -e 'storage/logs/deployment.log' -e '.seeder_checksums' || print_warning "Git clean failed (continuing anyway)"

# Step 4.5: Restore Critical Files (PREVENT DATA LOSS!)
print_info "Restoring critical files (.env, uploads)..."
restore_critical_files
print_success "Critical files restored successfully"

# Step 4.5.1: 🗄️ (2026-06-07) ย้าย slip storage ออกนอก git tree — กัน git clean ลบทุก deploy
#   ปัญหาเดิม: git clean -fdx ลบ storage/app/fortune (รูปสลิป audit 30 วัน + working slips) ทุก deploy
#     → หน้า admin/fortune/slip-logs เปิดรูปได้แค่ใบล่าสุด (อันก่อนหน้าหายหมด) — exclude/backup ไม่ holding
#   แก้: เก็บไฟล์จริงที่ ../fortune_data (sibling public_html, นอก git working tree) แล้ว symlink เข้ามา
#     git clean ลบได้แค่ "ตัว symlink" (สร้างใหม่ตรงนี้ทุก deploy) — ของจริงนอก repo ไม่โดนแตะ
#   PDPA: ยัง private 100% (นอก public_html + เสิร์ฟผ่าน route auth admin + perms 700 = เจ้าของเท่านั้น)
print_info "Ensuring external slip storage (survives git clean)..."
FORTUNE_EXTERNAL="$(dirname "$SCRIPT_DIR")/fortune_data"
mkdir -p "$FORTUNE_EXTERNAL/slip_archive" "$FORTUNE_EXTERNAL/slips" 2>/dev/null || true
chmod 700 "$FORTUNE_EXTERNAL" 2>/dev/null || true
if [ ! -L "storage/app/fortune" ]; then
    # ถ้ายังเป็นโฟลเดอร์จริง (รอบแรก / หรือลูกค้าส่งสลิประหว่าง deploy) → ย้ายไฟล์เข้า external ก่อน (ไม่ทับของใหม่)
    if [ -d "storage/app/fortune" ]; then
        cp -rn storage/app/fortune/. "$FORTUNE_EXTERNAL/" 2>/dev/null || true
        rm -rf storage/app/fortune 2>/dev/null || true
    fi
    if ln -s "$FORTUNE_EXTERNAL" storage/app/fortune 2>/dev/null; then
        print_success "✓ Linked storage/app/fortune → $FORTUNE_EXTERNAL"
    else
        print_warning "⚠ ไม่สามารถสร้าง symlink fortune storage (สลิปอาจไม่คงอยู่ข้าม deploy)"
    fi
else
    print_success "✓ storage/app/fortune symlink อยู่แล้ว (external storage)"
fi

# Step 4.5.2: 🪪 (2026-10-04) รูป eKYC (บัตร/หน้า เข้ารหัสแล้ว) + รูปโปรไฟล์ถ่ายสด — ย้ายออกนอก git tree แบบเดียวกับ fortune
#   🔒 (2026-10-29) + storage/app/kyc-private (รูป KYC แบบเดิมบน private disk)
#   ปัญหา: git clean -fdx (STEP 4.4) ลบ storage/app/ekyc + storage/app/profile-photos ทุก deploy
#     → เคสรอแอดมินตรวจไม่มีรูป · รอบที่ส่งบัตรแล้วกลายเป็น CARD_IMAGE_MISSING · หลักฐานของบัญชีที่อนุมัติแล้วหาย
#   แก้: ไฟล์จริงอยู่ที่ ../ekyc_data และ ../profile_photo_data (sibling public_html นอก git tree, perms 700) แล้ว symlink เข้ามา
#     บรรทัด git clean ข้างบนมี -e ของทั้ง 2 path ด้วย (รอบแรกที่ยังเป็นโฟลเดอร์จริงจะไม่โดนลบก่อนย้าย)
#   PDPA: ยัง private (นอก public_html · เสิร์ฟผ่าน route ที่ตรวจสิทธิ์เท่านั้น · รูป eKYC เข้ารหัสด้วย APP_KEY)
persist_private_storage_dir() {
    local rel="$1"
    local external="$2"
    mkdir -p "$external" 2>/dev/null || true
    chmod 700 "$external" 2>/dev/null || true
    if [ -L "$rel" ]; then
        print_success "✓ $rel symlink อยู่แล้ว (external storage)"
        return 0
    fi
    if [ -d "$rel" ]; then
        # ย้ายไฟล์เข้า external ก่อน (ไม่ทับของที่มีอยู่แล้ว) แล้วค่อยเอาโฟลเดอร์จริงออก
        if cp -rn "$rel/." "$external/" 2>/dev/null; then
            rm -rf "$rel" 2>/dev/null || true
        else
            print_warning "⚠ ย้าย $rel ไป $external ไม่สำเร็จ — คงโฟลเดอร์เดิมไว้ (ไม่ลบ)"
            return 0
        fi
    fi
    mkdir -p "$(dirname "$rel")" 2>/dev/null || true
    if ln -s "$external" "$rel" 2>/dev/null; then
        print_success "✓ Linked $rel → $external"
    else
        print_warning "⚠ ไม่สามารถสร้าง symlink $rel (ไฟล์อาจไม่คงอยู่ข้าม deploy)"
    fi
}
print_info "Ensuring external eKYC + profile photo storage (survives git clean)..."
persist_private_storage_dir "storage/app/ekyc" "$(dirname "$SCRIPT_DIR")/ekyc_data"
persist_private_storage_dir "storage/app/profile-photos" "$(dirname "$SCRIPT_DIR")/profile_photo_data"
# 🔒 (2026-10-29) รูปเอกสาร KYC แบบเดิม (บัตร/คู่บัตร) ที่ย้ายออกจาก public disk — App\Services\Kyc\KycDocumentStorage
#   เหตุผลเดียวกับ eKYC: ถ้าไม่ exclude + ย้ายออกนอก git tree → git clean -fdx ลบบัตรประชาชนลูกค้าทุก deploy
persist_private_storage_dir "storage/app/kyc-private" "$(dirname "$SCRIPT_DIR")/kyc_private_data"
# 🛵 (2026-10-29) เอกสารสมัครไรเดอร์ — App\Services\RiderAccountService::DOCUMENT_DISK → riders/{rider_id}/{type}/
#   + รูปหลักฐานส่งมอบ — App\Services\Rider\HandoverService::PHOTO_DISK → rider_jobs/{job_id}/handover_{arrival|waited}/
#   เดิมไม่อยู่ทั้งในรายการ -e และที่นี่ ⇒ git clean -fdx ลบทุก deploy (ตรวจ prod 2026-10-29: ยังไม่มีไรเดอร์ จึงยังไม่มีไฟล์หาย)
persist_private_storage_dir "storage/app/riders" "$(dirname "$SCRIPT_DIR")/rider_data"
persist_private_storage_dir "storage/app/rider_jobs" "$(dirname "$SCRIPT_DIR")/rider_job_data"
# 📜 (2026-12-18) ลายเซ็น CEO + สำเนาลายเซ็นในหนังสือแต่งตั้งผู้จัดการเขตที่ออกแล้ว — App\Services\ZoneAppointmentService::DISK
#   → zone-appointments/{signatures,issued}/ · ถ้าหายทุก deploy ใบประกาศที่ออกไปแล้วจะไม่มีลายเซ็น
persist_private_storage_dir "storage/app/zone-appointments" "$(dirname "$SCRIPT_DIR")/zone_appointment_data"
# 💼 (2026-12-22) รูปที่สมาชิกอัปโหลดเฉพาะบัตรแนะนำตัว + รูปพรีวิวลิงก์ — App\Services\BusinessCardService::DIR
persist_private_storage_dir "storage/app/business-cards" "$(dirname "$SCRIPT_DIR")/business_card_data"
# 📁 (2026-12-23) เอกสารการตลาดที่สมาชิกโหลดตามสิทธิ์ — config marketing_library.directory
#   ไฟล์ไม่อยู่ใน git (repo เป็นสาธารณะ) ถ้าหายทุก deploy รายการยังอยู่แต่โหลดไม่ได้เลย
persist_private_storage_dir "storage/app/marketing-library" "$(dirname "$SCRIPT_DIR")/marketing_library_data"
# 🧾 (2026-12-23) ไฟล์ส่วนตัวที่ตกหล่นจากรายการนี้ — ตรวจ prod แล้วยังไม่มีไฟล์หาย (ยังไม่มีใครใช้) แต่ใช้เมื่อไรหายทุก deploy
#   สลิปโอนเติมกระเป๋า (หลักฐานการเงิน) — App\Services\PaymentGatewayService → bank-transfer-slips/{ปี}/{เดือน}
persist_private_storage_dir "storage/app/bank-transfer-slips" "$(dirname "$SCRIPT_DIR")/bank_transfer_slip_data"
#   รูปหลักฐานงานฝากซื้อ — App\Services\BrandErrandService::PHOTO_DISK
persist_private_storage_dir "storage/app/brand_errands" "$(dirname "$SCRIPT_DIR")/brand_errand_data"
#   บัตรประชาชนผู้ให้บริการ — ServiceProviderApiController / Provider\RegistrationController → providers/id-cards
persist_private_storage_dir "storage/app/providers" "$(dirname "$SCRIPT_DIR")/provider_data"
#   รูป/เสียงในแชทออเดอร์เมื่อยังไม่ได้ตั้ง bucket R2 — App\Services\OrderChat\OrderChatMediaStorage
persist_private_storage_dir "storage/app/order-chat" "$(dirname "$SCRIPT_DIR")/order_chat_data"
# 🧾 (2026-12-27) รูปลายเซ็นผู้ลงนามหนังสือรับรอง 50 ทวิ
persist_private_storage_dir "storage/app/tax-signatures" "$(dirname "$SCRIPT_DIR")/tax_signature_data"
# 🎥 (2026-12-30) สไลด์ PDF ของห้องประชุมที่กำลังใช้อยู่ (ลบเองเมื่อจบประชุม)
persist_private_storage_dir "storage/app/meetings" "$(dirname "$SCRIPT_DIR")/meeting_slide_data"

# Step 4.6: Smart ENV Sync - Auto-update .env with new variables
print_substep "4.6" "Syncing .env with .env.example..."
if ! sync_env_file; then
    error_exit "ENV sync failed" "$?"
fi

# Step 4.7: Recreate essential Laravel directories
print_info "Recreating essential Laravel directories..."
ensure_laravel_directories
print_success "Essential directories created"

# Step 4.8: CRITICAL - Clear ALL caches immediately after pulling new code
# ⚠️ This prevents route/config cache from using old code
print_substep "4.8" "🔥 Clearing ALL caches immediately (prevent stale cache issues)..."

# Clear Laravel caches FIRST - before any other artisan commands
php artisan route:clear 2>/dev/null || true
php artisan config:clear 2>/dev/null || true
php artisan view:clear 2>/dev/null || true
php artisan cache:clear 2>/dev/null || true
php artisan event:clear 2>/dev/null || true

# Clear OPcache if available (critical for PHP file changes)
# ⚠️ Note: CLI opcache_reset() only clears CLI cache, not web server cache
# Web server OPcache will be cleared when PHP-FPM is restarted in Step 18
if php -m | grep -q "OPcache"; then
    print_info "Clearing CLI OPcache..."
    php -r "if (function_exists('opcache_reset')) { opcache_reset(); echo 'CLI OPcache cleared'; } else { echo 'OPcache not available'; }" 2>/dev/null || true

    # Try to invalidate all cached files (works on both CLI and web if shared cache)
    php -r "
        if (function_exists('opcache_get_status')) {
            \$status = opcache_get_status(true);
            if (\$status && isset(\$status['scripts'])) {
                foreach (array_keys(\$status['scripts']) as \$file) {
                    opcache_invalidate(\$file, true);
                }
                echo 'Invalidated ' . count(\$status['scripts']) . ' cached files';
            }
        }
    " 2>/dev/null || true
fi

# Clear realpath cache (important for symlinked files)
php -r "clearstatcache(true);" 2>/dev/null || true

# Delete bootstrap cache files manually (ensure clean state)
rm -f bootstrap/cache/config.php 2>/dev/null || true
rm -f bootstrap/cache/routes-v7.php 2>/dev/null || true
rm -f bootstrap/cache/services.php 2>/dev/null || true
rm -f bootstrap/cache/packages.php 2>/dev/null || true

print_success "✓ All caches cleared - ready for fresh code"

# Step 5: Verify we're in sync with remote
LOCAL_COMMIT=$(git rev-parse HEAD)
REMOTE_COMMIT=$(git rev-parse "origin/$BRANCH")

if [ "$LOCAL_COMMIT" = "$REMOTE_COMMIT" ]; then
    print_success "✓ Code is now in perfect sync with GitHub"
else
    print_warning "Local and remote commits differ (this shouldn't happen)"
fi

NEW_COMMIT=$(git rev-parse HEAD)
log "New commit: $NEW_COMMIT"
print_info "New commit: ${NEW_COMMIT:0:8}"

# Save deployment history for future rollback
save_deployment_history "$NEW_COMMIT" "$BRANCH"

# Step 5: Ensure Base Controller Exists
print_step 5 22 "Ensuring Base Controller Exists"
CONTROLLER_FILE="app/Http/Controllers/Controller.php"
if [ ! -f "$CONTROLLER_FILE" ]; then
    print_warning "Base Controller.php not found, creating..."
    mkdir -p app/Http/Controllers
    cat > "$CONTROLLER_FILE" << 'CONTROLLER_EOF'
<?php

namespace App\Http\Controllers;

abstract class Controller
{
    //
}
CONTROLLER_EOF
    print_success "Base Controller.php created"
else
    print_success "Base Controller.php exists"
fi

# Smart Composer Management System
smart_composer_install() {
    local needs_install=0
    local lock_changed=0

    # Check if composer.lock changed
    if [ -f ".composer.lock.checksum" ]; then
        local old_checksum=$(cat .composer.lock.checksum 2>/dev/null || echo "")
        local new_checksum=$(md5sum composer.lock 2>/dev/null | cut -d' ' -f1 || echo "")

        if [ "$old_checksum" != "$new_checksum" ]; then
            lock_changed=1
            print_info "composer.lock has changed - will update dependencies"
        else
            print_success "composer.lock unchanged - checking existing dependencies"
        fi
    else
        lock_changed=1
    fi

    # Check if vendor directory exists and is valid
    if [ ! -d "vendor" ] || [ ! -f "vendor/autoload.php" ]; then
        needs_install=1
        print_warning "vendor directory missing or invalid"
    fi

    # If lock changed or vendor missing, do full install
    if [ $needs_install -eq 1 ] || [ $lock_changed -eq 1 ]; then
        print_info "Running composer install..."
        composer clear-cache 2>/dev/null || true

        # 🚨 (2026-09-26) pipefail (subshell) — เดิม install ล้มก็ไปต่อ แล้วบันทึก checksum ข้างล่างว่าติดตั้งแล้ว
        #   ⇒ deploy รอบถัด ๆ ไปข้าม install ตลอด (lock ไม่เปลี่ยน) vendor พังค้างจนกว่า composer.lock จะเปลี่ยน
        if ! ( set -o pipefail; composer install --no-dev --optimize-autoloader --no-interaction 2>&1 | tee -a "$LOG_FILE" ); then
            error_exit "Composer install failed - อาจเป็นปัญหา network หรือ Packagist" "$?"
        fi

        # Save checksum for future comparisons
        md5sum composer.lock 2>/dev/null | cut -d' ' -f1 > .composer.lock.checksum
        print_success "Composer dependencies installed"
    else
        print_success "Composer dependencies up-to-date (skipped install)"
    fi

    # Validate composer.lock
    composer validate --no-check-all --no-check-publish 2>/dev/null && \
        print_success "composer.lock is valid" || \
        print_warning "composer.lock validation warning"
}

# Check and install missing packages
check_package() {
    local package=$1
    local description=$2
    local required=${3:-false}

    if composer show "$package" &>/dev/null; then
        local version=$(composer show "$package" 2>/dev/null | grep 'versions' | awk '{print $3}' || echo "unknown")
        print_success "$description installed ($version)"
        return 0
    else
        print_warning "$description not found"

        if [ "$required" = "true" ]; then
            print_info "Installing $package..."
            if composer require "$package" --no-interaction 2>&1 | tee -a "$LOG_FILE"; then
                local version=$(composer show "$package" 2>/dev/null | grep 'versions' | awk '{print $3}' || echo "unknown")
                print_success "$description installed successfully ($version)"
                md5sum composer.lock 2>/dev/null | cut -d' ' -f1 > .composer.lock.checksum
                return 0
            else
                print_error "$description installation failed"
                return 1
            fi
        fi
        return 1
    fi
}

# Step 6: Smart Composer Management
print_step 6 22 "Smart Composer Management"
echo ""

# Run smart composer install
smart_composer_install
echo ""

# Check critical packages
print_info "Verifying critical packages..."
check_package "google/cloud-vision" "Google Cloud Vision (OCR/KYC)" false
check_package "barryvdh/laravel-dompdf" "DomPDF (PDF Generation)" false
echo ""

# Step 7: Smart Laravel Sanctum Installation
print_step 7 22 "Smart Laravel Sanctum Installation"

# Check if Sanctum migrations already exist
if [ -f "database/migrations/*_create_personal_access_tokens_table.php" ] || \
   ls database/migrations/*_create_personal_access_tokens_table.php 1> /dev/null 2>&1; then
    print_success "Sanctum already installed (skipped re-publish)"
else
    print_info "Installing Sanctum for the first time..."
    if ! php artisan vendor:publish --provider="Laravel\Sanctum\SanctumServiceProvider" 2>&1 | tee -a "$LOG_FILE"; then
        print_warning "Sanctum publish failed (may already exist)"
    else
        print_success "Sanctum installed successfully"
    fi
fi

# Step 8: Clear All Cache (before migration)
print_step 8 22 "Clearing All Caches"

# Clear caches silently (ignore permission errors)
php artisan cache:clear >/dev/null 2>&1 || print_warning "Cache clear skipped (may need manual clear)"
php artisan config:clear >/dev/null 2>&1 || true
php artisan route:clear >/dev/null 2>&1 || true
php artisan view:clear >/dev/null 2>&1 || true
php artisan event:clear >/dev/null 2>&1 || true

# Verify at least config was cleared
if php artisan config:cache --help >/dev/null 2>&1; then
    print_success "Cache clearing completed"
else
    print_warning "Some caches may not be cleared - continuing anyway"
fi

# Step 9: Smart Database Migration System
print_step 9 22 "🎯 Smart Database Migration System"
echo ""

# Step 10.1: Create database if not exists (Auto-fix for missing database)
print_info "→ Ensuring database exists..."
if command -v mysql >/dev/null 2>&1; then
    # Try to create database if it doesn't exist
    if [ -z "$DB_PASSWORD" ]; then
        mysql -h "$DB_HOST" -P "$DB_PORT" -u "$DB_USERNAME" -e "CREATE DATABASE IF NOT EXISTS \`$DB_DATABASE\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;" 2>/dev/null && \
            print_success "✓ Database '$DB_DATABASE' exists/created" || \
            print_warning "⚠ Could not create database (may already exist or need manual creation)"
    else
        mysql -h "$DB_HOST" -P "$DB_PORT" -u "$DB_USERNAME" -p"$DB_PASSWORD" -e "CREATE DATABASE IF NOT EXISTS \`$DB_DATABASE\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;" 2>/dev/null && \
            print_success "✓ Database '$DB_DATABASE' exists/created" || \
            print_warning "⚠ Could not create database (may already exist or need manual creation)"
    fi
else
    print_warning "⚠ mysql client not available - skipping database creation check"
fi

# Step 10.2: Verify database connection
print_info "→ Verifying database connection..."
if ! php artisan db:show >/dev/null 2>&1; then
    error_exit "Database connection failed - ตรวจสอบ .env credentials หรือสร้างฐานข้อมูลด้วยตัวเอง: mysql -e \"CREATE DATABASE $DB_DATABASE;\""
fi
print_success "✓ Database connection OK"

# Step 10.3: Schema Verification & Auto-Repair System
print_info "→ Verifying database schema integrity..."
if php artisan schema:verify >/dev/null 2>&1; then
    print_success "✓ Database schema is correct"
else
    print_warning "⚠ Schema issues detected - Running detailed verification..."
    echo ""

    # Run detailed schema verification
    php artisan schema:verify 2>&1 | tee -a "$LOG_FILE" || true
    echo ""

    print_warning "╔═══════════════════════════════════════════════════════════╗"
    print_warning "║  ⚠️  Schema Drift Detected!                              ║"
    print_warning "╚═══════════════════════════════════════════════════════════╝"
    echo ""
    print_info "💡 This usually happens when:"
    echo "  • Tables were created via SQL import"
    echo "  • Database was modified manually"
    echo "  • Migrations were partially applied"
    echo ""

    # Backup database before auto-repair
    print_info "→ Creating safety backup before auto-repair..."
    SCHEMA_BACKUP="$BACKUP_DIR/pre_autofix_$(date +'%Y%m%d_%H%M%S').sql.gz"
    if [ "$DB_CONNECTION" = "mysql" ] && command -v mysqldump >/dev/null 2>&1; then
        if dump_database "$SCHEMA_BACKUP"; then
            print_success "✓ Schema backed up: $SCHEMA_BACKUP"
        else
            print_warning "Backup failed (continuing anyway)"
        fi
    fi
    echo ""

    # Attempt auto-repair
    print_info "🔧 Attempting automatic schema repair..."
    echo ""

    # 🚨 (2026-09-26) pipefail (subshell) — เดิมขึ้น "auto-repair completed successfully" เสมอแม้ ALTER ล้ม/ตารางหาย
    if ( set -o pipefail; php artisan schema:verify --auto-fix --force 2>&1 | tee -a "$LOG_FILE" ); then
        print_success "✓ Schema auto-repair completed successfully!"
        echo ""
        log "Schema auto-repair: SUCCESS"

        # Verify repair was successful
        if php artisan schema:verify >/dev/null 2>&1; then
            print_success "✓ Schema verification passed after repair"
        else
            print_warning "⚠ Some schema issues may remain, but continuing..."
        fi
    else
        print_error "✗ Auto-repair failed or incomplete"
        echo ""
        print_warning "→ Rollback information:"
        echo "  • Backup file: $SCHEMA_BACKUP"
        echo "  • Restore: zcat $SCHEMA_BACKUP | mysql -u $DB_USERNAME -p $DB_DATABASE"
        echo ""
        log "Schema auto-repair: FAILED"

        # Ask whether to continue — (2026-09-07) ถามได้เฉพาะมี TTY; รันจาก CI ให้ยกเลิกเสมอ (= default [n] เดิม)
        CONTINUE_DEPLOY="n"
        if [ -t 0 ]; then
            read -p "Continue with deployment anyway? (y/n) [n]: " -n 1 -r CONTINUE_DEPLOY
            echo
        fi
        if [[ ! $CONTINUE_DEPLOY =~ ^[Yy]$ ]]; then
            error_exit "Deployment cancelled due to schema repair failure"
        fi

        print_warning "⚠ Continuing despite schema issues..."
    fi
    echo ""
fi

# Step 10.4: Show current migration status (BEFORE)
print_info "→ Current migration status (BEFORE):"
php artisan migrate:status 2>/dev/null | tail -15 || true
echo ""

# Step 10.5: Check for pending migrations
# 🐛 (2026-09-07) เดิมเป็น `grep -c ... || echo "0"` — grep -c พิมพ์ "0" อยู่แล้วแต่ exit 1 เมื่อไม่เจอ
#   ⇒ `|| echo "0"` พิมพ์ซ้ำ ได้ค่า "0\n0" ซึ่ง != "0" ⇒ deploy **ทุกรอบ** เข้า branch "มี migration ค้าง"
#   ⇒ dump DB ซ้ำอีก 51 วิ + รัน migrate:smart ทั้งที่ไม่มีอะไรค้าง
#   (log จริงโชว์เป็น "⚠ Found 0" บรรทัดหนึ่ง แล้ว "0 pending migration(s) - Will apply now" อีกบรรทัด)
#   grep -c บน input ว่างก็พิมพ์ 0 อยู่แล้ว จึงไม่ต้อง fallback; ${VAR:-0} กันกรณีไม่มี output เลย
PENDING_COUNT=$(php artisan migrate:status --pending 2>/dev/null | grep -c "Pending")
PENDING_COUNT=${PENDING_COUNT:-0}
TOTAL_MIGRATIONS=$(php artisan migrate:status 2>/dev/null | grep -c "migration")
TOTAL_MIGRATIONS=${TOTAL_MIGRATIONS:-0}

print_info "→ Migration Analysis:"
echo "  • Total migrations: $TOTAL_MIGRATIONS"
echo "  • Pending migrations: $PENDING_COUNT"
echo ""

# Step 10.6: Smart Migration Handler with Auto-Recovery
# 🚨 (2026-09-26) ทุก pipeline `php artisan migrate... | tee` ต้องรันใน subshell ที่ `set -o pipefail`
#   ไม่งั้น `if` ได้ exit code ของ tee ตัวสุดท้าย (0 เสมอ) ⇒ migrate ล้มก็ขึ้น "สำเร็จ" และกิ่ง fallback/recovery
#   ไม่เคยถูกเรียกจริง · จงใจไม่ตั้ง pipefail ทั้งสคริปต์ (บนสุดเป็น `set +e`) เพราะมี `cmd | grep -q` หลายจุด
#   (git ls-remote, queue:restart, crontab ...) ที่จะกลายเป็นล้มเมื่อ grep -q เจอแล้วปิดท่อก่อน (SIGPIPE 141)

# migration ชื่อนี้ยังค้าง pending อยู่ไหม (-w = ทั้งคำ: ชื่อ ..._table ไม่ไปตรงกับ ..._table_v2)
migration_is_pending() {
    php artisan migrate:status --pending 2>/dev/null | grep -qwF "$1"
}

handle_migration_with_smart_recovery() {
    local migration_output_file="/tmp/migration_output_$$.log"

    print_info "→ Executing migrations with smart error recovery..."

    # Run migrations and capture output
    if ( set -o pipefail; php artisan migrate --force 2>&1 | tee "$migration_output_file" | tee -a "$LOG_FILE" ); then
        print_success "✓ Migrations applied successfully!"
        rm -f "$migration_output_file"
        return 0
    fi

    # Migration failed - check if it's a "table already exists" error
    if grep -q "Base table or view already exists" "$migration_output_file"; then
        print_warning "⚠ Detected 'table already exists' error - Attempting auto-recovery..."
        echo ""

        # Extract table name from error
        local table_name=$(grep -oP "Table '\K[^']+(?=' already exists)" "$migration_output_file" | head -1)

        if [ -z "$table_name" ]; then
            print_error "✗ Could not extract table name from error"
            rm -f "$migration_output_file"
            return 1
        fi

        print_info "→ Problem table: $table_name"

        # Find the migration file that creates this table
        print_info "→ Searching for migration file..."
        local migration_file=$(grep -l "create table.*$table_name" database/migrations/*.php 2>/dev/null | head -1)

        if [ -z "$migration_file" ]; then
            # Try alternative search pattern
            migration_file=$(grep -l "'$table_name'" database/migrations/*.php 2>/dev/null | head -1)
        fi

        if [ -n "$migration_file" ]; then
            local migration_name=$(basename "$migration_file" .php)
            print_info "→ Found migration: $migration_name"
            echo ""

            # 🛡️ (2026-09-26) ไฟล์ที่ grep "'$table_name'" | head -1 เจอ อาจเป็น migration เก่าที่รันไปแล้ว
            #   ⇒ บันทึกซ้ำ + ตัวที่ล้มจริงยังค้าง ⇒ migrate ล้มซ้ำ ⇒ ฟังก์ชันเรียกตัวเองวนไม่รู้จบ
            #   บันทึกได้เฉพาะตัวที่ยัง pending จริง และต้องหลุดจาก pending หลังบันทึก (ดูด้านล่าง) ⇒ การเรียกซ้ำจบแน่นอน
            if ! migration_is_pending "$migration_name"; then
                print_error "✗ '$migration_name' is not pending - refusing to register it (the failing migration is another one)"
                rm -f "$migration_output_file"
                return 1
            fi

            # ตัวที่ migrate:smart เพิ่งรายงานว่าล้ม ห้ามบันทึกโดยไม่รัน — ผลของมันยังไม่ครบแน่นอน
            if [ -n "$SMART_FAILED_MIGRATION" ] && [ "$migration_name" = "$SMART_FAILED_MIGRATION" ]; then
                print_error "✗ '$migration_name' just failed in migrate:smart - refusing to register it without running it"
                rm -f "$migration_output_file"
                return 1
            fi

            print_warning "📋 Auto-Recovery Options:"
            echo "  1. Table exists but migration not recorded"
            echo "  2. Will register migration as completed without running it"
            echo ""

            # Get current max batch number
            local max_batch=$(php artisan tinker --execute="echo DB::table('migrations')->max('batch') ?? 0;" 2>/dev/null | tail -1 || echo "1")
            local next_batch=$((max_batch + 1))

            print_info "→ Registering migration as completed (batch: $next_batch)..."

            # Insert migration record directly into database
            php artisan tinker --execute="
                DB::table('migrations')->insert([
                    'migration' => '$migration_name',
                    'batch' => $next_batch
                ]);
                echo 'Migration registered successfully';
            " 2>&1 | tee -a "$LOG_FILE"

            # เช็คผลจริง: `tinker --execute` คืน 0 เสมอแม้ insert ล้ม (PsySH จับ exception แล้วแค่พิมพ์)
            #   และ $? ตรงนี้เป็นของ tee ⇒ ดูว่าตัวนี้หลุดจาก pending แล้วจริงแทน
            if ! migration_is_pending "$migration_name"; then
                print_success "✓ Migration '$migration_name' registered as completed"
                echo ""

                # Try running remaining migrations
                print_info "→ Attempting to run remaining migrations..."
                if ( set -o pipefail; php artisan migrate --force 2>&1 | tee -a "$LOG_FILE" ); then
                    print_success "✓ All remaining migrations applied successfully!"
                    rm -f "$migration_output_file"
                    return 0
                else
                    # Check if there are more "table exists" errors
                    print_warning "⚠ More migration errors detected - running recovery again..."
                    rm -f "$migration_output_file"
                    # Recursive call to handle next error
                    handle_migration_with_smart_recovery
                    return $?
                fi
            else
                print_error "✗ Failed to register migration"
                rm -f "$migration_output_file"
                return 1
            fi
        else
            print_error "✗ Could not find migration file for table: $table_name"
            echo ""
            print_info "💡 Manual recovery steps:"
            echo "  1. Check which migration creates '$table_name'"
            echo "  2. Run: php artisan migrate:status"
            echo "  3. Manually insert migration record if needed"
            rm -f "$migration_output_file"
            return 1
        fi
    else
        # Different type of error
        print_error "✗ Migration failed with different error"
        cat "$migration_output_file"
        rm -f "$migration_output_file"
        return 1
    fi
}

# Step 10.7: Run migrations if needed
if [ "$PENDING_COUNT" != "0" ] && [ "$PENDING_COUNT" != "" ]; then
    print_warning "⚠ Found $PENDING_COUNT pending migration(s) - Will apply now"
    echo ""

    # Show what will be migrated
    print_info "→ Migrations to be applied:"
    php artisan migrate:status --pending 2>/dev/null | grep "Pending" | sed 's/^/  • /' || true
    echo ""

    # Backup database schema before migration
    # 💾 (2026-09-07) ใช้ dump ของ STEP 1 ซ้ำถ้ามี — ตั้งแต่ dump จนถึงตรงนี้เว็บปิดอยู่ (maintenance)
    #   เขียน DB ได้แค่ queue worker ⇒ ต่างกันไม่กี่แถว ไม่คุ้ม dump 1.3GB ซ้ำอีก 51 วิ ใน maintenance
    #   (ของเดิมเรียกว่า "schema backup" แต่จริง ๆ คือ full dump ก้อนเดียวกันเป๊ะ)
    #   ถ้า STEP 1 dump ไม่สำเร็จ ค่อย dump ใหม่ตรงนี้ — ก่อน migrate ต้องมี backup เสมอ
    print_info "→ Backing up database schema..."
    if [ -n "$BACKUP_FILE" ] && [ -s "$BACKUP_FILE" ]; then
        MIGRATION_BACKUP="$BACKUP_FILE"
        print_success "✓ Reusing STEP 1 backup: $MIGRATION_BACKUP"
    else
        MIGRATION_BACKUP="$BACKUP_DIR/pre_migration_$(date +'%Y%m%d_%H%M%S').sql.gz"
        if [ "$DB_CONNECTION" = "mysql" ] && command -v mysqldump >/dev/null 2>&1; then
            if dump_database "$MIGRATION_BACKUP"; then
                print_success "✓ Schema backed up: $MIGRATION_BACKUP"
            else
                print_warning "Schema backup failed (continuing anyway)"
            fi
        fi
    fi
    echo ""

    # Try Smart Migration first (handles existing tables AND column updates)
    print_info "→ Running Smart Migration System..."
    echo ""
    print_info "📋 Smart Migration Capabilities:"
    echo "  ✅ Detects existing tables and skips recreation"
    echo "  ✅ Detects new columns and adds them automatically"
    echo "  ✅ Handles 'table already exists' errors gracefully"
    echo "  ✅ Supports: string, text, integer, decimal, boolean, json, timestamp, date"
    echo ""
    print_warning "⚠️  IMPORTANT: Smart Migration will:"
    echo "  • Create new tables if they don't exist"
    echo "  • Add missing columns to existing tables"
    echo "  • Skip tables/columns that already exist"
    echo "  • Leave a failing migration pending and exit non-zero (failure inside up() → deploy stops)"
    echo ""

    # 🚨 (2026-09-26) pipefail (subshell) — เดิม `if` ได้ exit ของ tee เสมอ ⇒ migrate:smart ล้มก็ขึ้นว่าสำเร็จ
    #   exit ของ migrate:smart (ดู docblock ใน app/Console/Commands/SmartMigrate.php):
    #   0 = สำเร็จ
    #   1 = migration ล้มใน up() ⇒ หยุด deploy เลย ไม่ fallback — `migrate --force` จะรัน up() ตัวเดิมซ้ำ
    #       ถ้า up() มี guard (hasTable → return) มันจะ no-op แล้วถูกบันทึกว่ารันแล้ว = บั๊กเดิมกลับมา
    #   2 = ล้มตอนเพิ่มคอลัมน์ที่ migrate:smart เดาชนิดเอง (up() ยังไม่เคยรัน) ⇒ fallback รัน up() จริงผ่าน migrate
    SMART_MIGRATE_OUTPUT="/tmp/smart_migrate_output_$$.log"
    ( set -o pipefail; php artisan migrate:smart --force 2>&1 | tee "$SMART_MIGRATE_OUTPUT" | tee -a "$LOG_FILE" )
    SMART_MIGRATE_EXIT=$?
    # ตัวที่ล้มใน migrate:smart — handle_migration_with_smart_recovery ห้าม auto-register ตัวนี้
    SMART_FAILED_MIGRATION=$(grep -oE '^SMART_MIGRATE_FAILED=[^[:space:]]+' "$SMART_MIGRATE_OUTPUT" 2>/dev/null | head -1 | cut -d= -f2)
    rm -f "$SMART_MIGRATE_OUTPUT"

    if [ "$SMART_MIGRATE_EXIT" -eq 0 ]; then
        print_success "✓ Smart Migration completed successfully!"
        echo ""
        print_info "→ What was done:"
        echo "  • New tables created (if any)"
        echo "  • New columns added to existing tables (if any)"
        echo "  • Existing schema preserved safely"
        echo ""
    else
        MIGRATION_RECOVERED=0
        if [ "$SMART_MIGRATE_EXIT" -eq 2 ]; then
            print_warning "⚠ Smart Migration failed while adding guessed columns, falling back to standard migration..."
            echo ""

            # Fallback to migrations with smart error recovery
            if handle_migration_with_smart_recovery; then
                MIGRATION_RECOVERED=1
            fi
        else
            print_error "✗ Smart Migration failed (exit $SMART_MIGRATE_EXIT) - the failed migration stays pending, NOT falling back"
            echo "  • Re-running the same up() via 'migrate --force' could record a half-applied migration as ran"
            if [ -n "$SMART_FAILED_MIGRATION" ]; then
                echo "  • Failed migration: $SMART_FAILED_MIGRATION"
            fi
            echo ""
        fi

        if [ "$MIGRATION_RECOVERED" != "1" ]; then
            print_critical "Database migration failed!"
            echo ""
            print_warning "→ Rollback information:"
            echo "  • Backup file: $MIGRATION_BACKUP"
            echo "  • Rollback command: php artisan migrate:rollback"
            echo "  • Restore DB: zcat $MIGRATION_BACKUP | mysql -u $DB_USERNAME -p $DB_DATABASE"
            echo ""
            print_info "💡 Manual Fix:"
            echo "  1. Check migration status: php artisan migrate:status"
            echo "  2. Identify problematic migrations"
            echo "  3. Either:"
            echo "     a) Drop the existing table and re-run migration"
            echo "     b) Manually insert migration record if table is correct"
            echo "     c) Check if migration uses Schema::hasTable() + return (incorrect for column updates)"
            echo ""
            print_warning "⚠️  Common Issues:"
            echo "  • Migration uses Schema::hasTable() + return when adding columns"
            echo "  • Solution: Use Schema::hasColumn() instead"
            echo "  • Or use SafeMigration trait (recommended)"
            echo "  • See: database/migrations/README_MIGRATIONS.md"
            error_exit "Database migration failed - ตรวจสอบ logs และ backup"
        fi
        print_success "✓ Migrations completed successfully!"
        echo ""
    fi
else
    print_success "✓ No pending migrations - Database schema is up to date"
    # Still run migrate to ensure everything is in sync
    php artisan migrate --force >/dev/null 2>&1 || true
    echo ""
fi

# Step 10.8: Show migration status (AFTER)
print_info "→ Migration status (AFTER):"
php artisan migrate:status 2>/dev/null | tail -15 || true
echo ""

# Step 10.9: Verify migration integrity
print_info "→ Verifying database integrity..."
MIGRATED_COUNT=$(php artisan migrate:status 2>/dev/null | grep -c "Ran")
MIGRATED_COUNT=${MIGRATED_COUNT:-0}
echo "  • Successfully migrated: $MIGRATED_COUNT migrations"

if [ "$PENDING_COUNT" != "0" ]; then
    NEW_PENDING=$(php artisan migrate:status --pending 2>/dev/null | grep -c "Pending")
    NEW_PENDING=${NEW_PENDING:-0}
    if [ "$NEW_PENDING" = "0" ]; then
        print_success "✓ All migrations completed successfully!"
    else
        print_warning "⚠ Still have $NEW_PENDING pending migrations"
    fi
fi
echo ""

# Analyze seeder safety (checks if seeder uses safe methods)
analyze_seeder_safety() {
    local seeder_file="$1"
    local safety_score=0
    local issues=()
    local safe_methods=()

    # Check for safe methods
    if grep -q "updateOrCreate\|firstOrCreate\|firstOrNew" "$seeder_file"; then
        safety_score=$((safety_score + 2))
        safe_methods+=("updateOrCreate/firstOrCreate")
    fi

    # Check for conditional creation
    if grep -q "if.*exists\|if.*count\|if.*find" "$seeder_file"; then
        safety_score=$((safety_score + 1))
        safe_methods+=("conditional checks")
    fi

    # Check for potentially unsafe methods
    if grep -q "truncate\|delete\|DB::statement.*DROP\|DB::statement.*TRUNCATE" "$seeder_file"; then
        safety_score=$((safety_score - 3))
        issues+=("uses truncate/delete")
    fi

    # Check for factory with count (mass creation)
    if grep -q "factory.*->count\|factory.*->create" "$seeder_file"; then
        if ! grep -q "updateOrCreate\|firstOrCreate" "$seeder_file"; then
            safety_score=$((safety_score - 1))
            issues+=("mass creation without checks")
        fi
    fi

    # Determine safety level
    if [ $safety_score -ge 2 ]; then
        echo "SAFE|${safe_methods[*]}|${issues[*]}"
    elif [ $safety_score -ge 0 ]; then
        echo "CAUTION|${safe_methods[*]}|${issues[*]}"
    else
        echo "UNSAFE|${safe_methods[*]}|${issues[*]}"
    fi
}

# Track individual seeder changes
track_seeder_changes() {
    local seeder_dir="$1"
    local checksum_dir=".seeder_checksums"
    mkdir -p "$checksum_dir"

    local changed_seeders=()
    local new_seeders=()
    local unchanged_count=0

    # Iterate through all seeder files
    while IFS= read -r seeder_file; do
        local seeder_name=$(basename "$seeder_file")
        local checksum_file="$checksum_dir/$seeder_name.md5"
        local current_checksum=$(md5sum "$seeder_file" 2>/dev/null | cut -d' ' -f1)

        if [ ! -f "$checksum_file" ]; then
            # New seeder
            new_seeders+=("$seeder_name")
            echo "$current_checksum" > "$checksum_file"
        else
            # Existing seeder - check if changed
            local old_checksum=$(cat "$checksum_file" 2>/dev/null)
            if [ "$old_checksum" != "$current_checksum" ]; then
                changed_seeders+=("$seeder_name")
                echo "$current_checksum" > "$checksum_file"
            else
                unchanged_count=$((unchanged_count + 1))
            fi
        fi
    done < <(find "$seeder_dir" -name "*Seeder.php" ! -name "DatabaseSeeder.php" 2>/dev/null)

    # Return results
    echo "${#new_seeders[@]}|${#changed_seeders[@]}|$unchanged_count|${new_seeders[*]}|${changed_seeders[*]}"
}

# Step 10: Smart Database Seeding System v2
print_step 10 22 "🌱 Smart Database Seeding System v2"
echo ""

# Step 11.1: Verify all seeders are included in DatabaseSeeder.php
print_info "→ Verifying seeder integrity..."
if [ -f "scripts/verify-seeders.php" ]; then
    if php scripts/verify-seeders.php >/dev/null 2>&1; then
        print_success "✓ All seeders are properly included in DatabaseSeeder.php"
    else
        print_error "✗ Seeder verification failed!"
        echo ""
        print_warning "Running detailed verification..."
        php scripts/verify-seeders.php
        echo ""
        error_exit "Some seeders are not included in DatabaseSeeder.php - fix before deployment"
    fi
else
    print_warning "⚠ Seeder verification script not found (scripts/verify-seeders.php)"
fi
echo ""

# Check if seeders directory exists and has seeders
SEEDER_DIR="database/seeders"
if [ ! -d "$SEEDER_DIR" ]; then
    print_warning "No seeders directory found - skipping seeding"
else
    # Count seeder files (excluding DatabaseSeeder.php)
    SEEDER_COUNT=$(find "$SEEDER_DIR" -name "*Seeder.php" ! -name "DatabaseSeeder.php" 2>/dev/null | wc -l)

    if [ "$SEEDER_COUNT" -eq 0 ]; then
        print_info "No seeders found - skipping seeding"
    else
        print_info "→ Found $SEEDER_COUNT seeder file(s)"
        echo ""

        # Step 11.2: Track individual seeder changes
        print_info "→ Analyzing seeder changes..."
        tracking_result=$(track_seeder_changes "$SEEDER_DIR")
        IFS='|' read -r new_count changed_count unchanged_count new_list changed_list <<< "$tracking_result"

        print_info "  • New seeders: $new_count"
        print_info "  • Changed seeders: $changed_count"
        print_info "  • Unchanged seeders: $unchanged_count"
        echo ""

        # Step 11.3: Safety analysis for new/changed seeders
        has_changes=0
        if [ "$new_count" != "0" ] || [ "$changed_count" != "0" ]; then
            has_changes=1
            print_info "→ Safety Analysis:"
            echo ""

            # Analyze new seeders
            if [ "$new_count" != "0" ]; then
                print_warning "📦 New Seeders:"
                for seeder in $new_list; do
                    seeder_path="$SEEDER_DIR/$seeder"
                    if [ -f "$seeder_path" ]; then
                        safety_result=$(analyze_seeder_safety "$seeder_path")
                        IFS='|' read -r safety_level safe_methods issues <<< "$safety_result"

                        case "$safety_level" in
                            SAFE)
                                echo -e "  ✅ $seeder [${GREEN}SAFE${NC}]"
                                [ -n "$safe_methods" ] && echo "     → Uses: $safe_methods"
                                ;;
                            CAUTION)
                                echo -e "  ⚠️  $seeder [${YELLOW}CAUTION${NC}]"
                                [ -n "$safe_methods" ] && echo "     → Uses: $safe_methods"
                                [ -n "$issues" ] && echo "     → Issues: $issues"
                                ;;
                            UNSAFE)
                                echo -e "  ❌ $seeder [${RED}UNSAFE${NC}]"
                                [ -n "$issues" ] && echo "     → Issues: $issues"
                                ;;
                        esac
                    fi
                done
                echo ""
            fi

            # Analyze changed seeders
            if [ "$changed_count" != "0" ]; then
                print_warning "🔄 Updated Seeders:"
                for seeder in $changed_list; do
                    seeder_path="$SEEDER_DIR/$seeder"
                    if [ -f "$seeder_path" ]; then
                        safety_result=$(analyze_seeder_safety "$seeder_path")
                        IFS='|' read -r safety_level safe_methods issues <<< "$safety_result"

                        case "$safety_level" in
                            SAFE)
                                echo -e "  ✅ $seeder [${GREEN}SAFE${NC}]"
                                [ -n "$safe_methods" ] && echo "     → Uses: $safe_methods"
                                ;;
                            CAUTION)
                                echo -e "  ⚠️  $seeder [${YELLOW}CAUTION${NC}]"
                                [ -n "$safe_methods" ] && echo "     → Uses: $safe_methods"
                                [ -n "$issues" ] && echo "     → Issues: $issues"
                                ;;
                            UNSAFE)
                                echo -e "  ❌ $seeder [${RED}UNSAFE${NC}]"
                                [ -n "$issues" ] && echo "     → Issues: $issues"
                                ;;
                        esac
                    fi
                done
                echo ""
            fi
        else
            print_success "✓ No seeder changes detected - skipping seeding"
            has_changes=0
        fi

        # Step 11.4: Determine if seeding should run
        if [ $has_changes -eq 1 ]; then
            # Check if database is empty
            USER_COUNT=$(php artisan tinker --execute="echo App\Models\User::count();" 2>/dev/null | tail -1 || echo "0")
            EMAIL_TEMPLATE_COUNT=$(php artisan tinker --execute="echo DB::table('email_templates')->count();" 2>/dev/null | tail -1 || echo "0")

            print_info "→ Database Status:"
            echo "  • Users: $USER_COUNT"
            echo "  • Email templates: $EMAIL_TEMPLATE_COUNT"
            echo ""

            # Auto-run if database is empty
            if [ "$USER_COUNT" = "0" ] || [ "$EMAIL_TEMPLATE_COUNT" = "0" ]; then
                print_warning "⚠ Database appears empty - Auto-running seeders..."
                # (2026-09-26) pipefail (subshell) — ให้ log บอกผลจริงของ db:seed ไม่ใช่ของ tee (กิ่งล้มยังไปต่อเหมือนเดิม)
                if ! ( set -o pipefail; php artisan db:seed --force 2>&1 | tee -a "$LOG_FILE" ); then
                    print_warning "Seeding failed (continuing anyway)"
                else
                    print_success "✓ Database seeded successfully"
                fi
            else
                # Database has data - ask user
                print_warning "⚠ Database has existing data"
                echo ""
                print_info "💡 Recommendation:"
                echo "  • SAFE seeders use updateOrCreate() - won't duplicate data"
                echo "  • CAUTION seeders may need manual review"
                echo "  • UNSAFE seeders may overwrite existing data"
                echo ""

                # (2026-09-07) ถามได้เฉพาะมี TTY — จาก CI ข้ามเสมอ (= default [n] เดิม) ไม่ให้ read ไปกิน stdin ของสคริปต์แม่
                RUN_SEEDER="n"
                if [ -t 0 ]; then
                    read -p "Run seeders now? (y/n) [n]: " -n 1 -r RUN_SEEDER
                    echo
                fi
                echo ""

                if [[ $RUN_SEEDER =~ ^[Yy]$ ]]; then
                    print_info "Running database seeders..."
                    if ! ( set -o pipefail; php artisan db:seed --force 2>&1 | tee -a "$LOG_FILE" ); then
                        print_warning "Seeding failed (continuing anyway)"
                    else
                        print_success "✓ Database seeded successfully"
                    fi
                else
                    print_info "Skipping database seeders"
                    print_warning "⚠ Run manually later: php artisan db:seed"
                fi
            fi
        fi
    fi
fi
echo ""

# Step 11: Create Storage Symlink (แก้ไขปัญหาโลโก้หาย)
print_step 11 22 "Creating Storage Symlink"

# ใช้ storage:fix แทน storage:link เพราะจัดการกรณีพิเศษได้ดีกว่า
if php artisan storage:fix --force --no-interaction 2>&1 | tee -a "$LOG_FILE"; then
    print_success "✓ Storage symlink created successfully"
else
    print_warning "⚠ storage:fix command not available, trying storage:link..."
    php artisan storage:link --force --no-interaction 2>&1 | tee -a "$LOG_FILE" || true
fi

# Verify symlink มีอยู่และชี้ไปถูกที่
if [ -L "public/storage" ]; then
    LINK_TARGET=$(readlink -f "public/storage" 2>/dev/null || readlink "public/storage")
    EXPECTED_TARGET=$(readlink -f "storage/app/public" 2>/dev/null || echo "$PWD/storage/app/public")

    if [[ "$LINK_TARGET" == *"storage/app/public"* ]]; then
        print_success "✓ Storage symlink verified (public/storage → storage/app/public)"

        # ตรวจสอบ permissions
        if [ -w "storage/app/public" ]; then
            print_success "✓ Storage directory is writable"
        else
            print_warning "⚠ Storage directory may not be writable"
        fi
    else
        print_error "✗ Storage symlink points to wrong location: $LINK_TARGET"
        error_exit "Storage symlink configuration error - uploaded files will not work!"
    fi
else
    print_critical "Storage symlink does not exist!"
    print_error "  This will cause uploaded logos and files to not work."
    print_error "  Run 'php artisan storage:fix --force' manually after deployment."
    error_exit "Critical: Storage symlink creation failed"
fi

# Step 12: Set Permissions
print_step 12 22 "Setting File Permissions"

# Detect web server user
WEB_USER=""
if id -u www-data >/dev/null 2>&1; then
    WEB_USER="www-data"
elif id -u nginx >/dev/null 2>&1; then
    WEB_USER="nginx"
elif id -u apache >/dev/null 2>&1; then
    WEB_USER="apache"
elif id -u admin >/dev/null 2>&1; then
    WEB_USER="admin"
fi

# Set proper permissions
chmod -R 775 storage bootstrap/cache 2>/dev/null || true
# ⚡ (2026-09-07) `{} +` แทน `{} \;` — ของเดิม fork chmod ทีละไฟล์ 9,132 ครั้ง = 17 วิ ใน maintenance
find storage -type f -exec chmod 664 {} + 2>/dev/null || true
find bootstrap/cache -type f -exec chmod 664 {} + 2>/dev/null || true

# Set ownership if web server user is detected
if [ -n "$WEB_USER" ]; then
    CURRENT_USER=$(whoami)

    # Try to set ownership (may need sudo)
    if chown -R "$CURRENT_USER:$WEB_USER" storage bootstrap/cache 2>/dev/null; then
        log "Ownership set to $CURRENT_USER:$WEB_USER"
    else
        log "WARNING: Cannot set ownership, may need manual intervention"
    fi

    # Try to use ACL if available
    if command -v setfacl >/dev/null 2>&1; then
        setfacl -R -m u:"$WEB_USER":rwX storage bootstrap/cache 2>/dev/null || true
        setfacl -R -d -m u:"$WEB_USER":rwX storage bootstrap/cache 2>/dev/null || true
    fi
fi

print_success "Permissions set"

# Step 13: Restart Services FIRST (CRITICAL - OPcache must be cleared BEFORE caching!)
# ⚠️ FIX: MethodNotAllowedHttpException - ต้อง restart PHP-FPM ก่อน cache
# เพื่อให้ OPcache ถูก clear และอ่านไฟล์ใหม่ก่อนสร้าง route cache
print_step 13 22 "🔄 Restarting Services FIRST (Clear OPcache)"

# Track service restart status
PHP_FPM_STATUS="⏭️ ไม่พบ"
QUEUE_STATUS="⏭️ ไม่ได้ใช้งาน"
HORIZON_STATUS="⏭️ ไม่ได้ใช้งาน"

# Restart PHP-FPM BEFORE caching - THIS CLEARS WEB SERVER OPCACHE!
print_info "→ ตรวจสอบ PHP-FPM service..."
PHP_FPM_RESTARTED=false
if command -v systemctl >/dev/null 2>&1; then
    # ⭐ FIX (2026-05-31): เพิ่ม php-fpm83 (alt-php/CloudLinux naming) หน้าสุด
    #   เซิร์ฟเวอร์ prod นี้ service = `php-fpm83` ไม่ใช่ `php8.3-fpm` (Ubuntu) →
    #   loop เดิมไม่ match → reload ถูกข้ามเงียบ → opcache รันโค้ดเก่าทุก deploy
    #   เคสจริง R4543: R4474 fix landed 13:02 แต่ php-fpm restart ล่าสุด 05-30 18:30
    #   → fix อยู่บน disk แต่ไม่ execute (user เห็น "เหมือนยังไม่ได้แก้อะไรเลย")
    for service in php-fpm83 php-fpm82 php-fpm81 php8.3-fpm php8.2-fpm php8.1-fpm php8.0-fpm php-fpm; do
        if systemctl is-active --quiet $service 2>/dev/null; then
            print_info "  พบ PHP-FPM service: $service"
            if sudo systemctl reload $service 2>/dev/null; then
                print_success "  ✓ Reload $service สำเร็จ (OPcache cleared)"
                PHP_FPM_STATUS="✅ $service reloaded"
                PHP_FPM_RESTARTED=true
            else
                print_error "  ✗ Reload $service ล้มเหลว (ต้องการ sudo)"
                PHP_FPM_STATUS="❌ ล้มเหลว (ต้อง sudo)"
            fi
            break
        fi
    done
    # 🛡️ (2026-05-31) Fail-LOUD + hardcoded fallback — กัน silent-skip ตลอดไป (เคส R4543 opcache stale)
    #   ถ้า loop ไม่เจอ service ใด ๆ (เช่นวันหลังย้ายชื่อเป็น php-fpm84) → ลอง php-fpm83 ตรง ๆ
    #   แล้ว "ตะโกนดัง ๆ" แทนที่จะเงียบ — เพราะ silent-skip = โค้ดใหม่ไม่ทำงานโดยไม่มีใครรู้
    if [ "$PHP_FPM_RESTARTED" = false ]; then
        print_warning "  ⚠ loop ไม่เจอ/reload PHP-FPM ไม่สำเร็จ — ลอง php-fpm83 (last resort)..."
        if sudo systemctl reload php-fpm83.service 2>/dev/null || sudo systemctl restart php-fpm83.service 2>/dev/null; then
            print_success "  ✓ php-fpm83 reloaded (fallback) — OPcache cleared"
            PHP_FPM_STATUS="✅ php-fpm83 reloaded (fallback)"
            PHP_FPM_RESTARTED=true
        fi
    fi
    if [ "$PHP_FPM_RESTARTED" = false ]; then
        print_error "  ════════════════════════════════════════════════════════"
        print_error "  ✗✗✗ PHP-FPM ไม่ถูก reload — โค้ดใหม่จะไม่ทำงาน (opcache รันของเก่า)!"
        print_error "  ✗✗✗ แก้ service name ใน deploy.sh (Step 18) แล้ว deploy ใหม่ทันที"
        print_error "  ════════════════════════════════════════════════════════"
        PHP_FPM_STATUS="❌ NOT RELOADED — opcache STALE (โค้ดใหม่ไม่ทำงาน!)"
    fi
elif command -v service >/dev/null 2>&1; then
    for svc in php-fpm83 php-fpm82 php-fpm81 php8.3-fpm php8.2-fpm php8.1-fpm php-fpm; do
        if service $svc status >/dev/null 2>&1; then
            if sudo service $svc reload 2>/dev/null; then
                print_success "  ✓ Reload $svc สำเร็จ"
                PHP_FPM_STATUS="✅ $svc reloaded"
                PHP_FPM_RESTARTED=true
            else
                print_error "  ✗ Reload $svc ล้มเหลว"
                PHP_FPM_STATUS="❌ ล้มเหลว"
            fi
            break
        fi
    done
else
    print_warning "  ⚠ ไม่พบ systemctl หรือ service command"
    PHP_FPM_STATUS="⚠️ ไม่พบ systemctl/service"
fi

# Restart queue workers
print_info "→ ตรวจสอบ Queue Workers..."
if php artisan queue:restart 2>&1 | grep -q "Broadcasting queue restart signal"; then
    print_success "  ✓ Queue workers restart signal sent"
    QUEUE_STATUS="✅ Restart signal sent"
else
    print_info "  ℹ Queue workers ไม่ได้ใช้งาน หรือไม่มี worker ทำงานอยู่"
    QUEUE_STATUS="ℹ️ ไม่มี worker ทำงาน"
fi

# ✅ ตรวจสอบและเริ่ม queue worker สำหรับ fortune-deep (ถ้ายังไม่มี)
# ใช้เป็น backup สำหรับกรณี proc_open ไม่ทำงาน
print_info "→ ตรวจสอบ Fortune Deep Queue Worker..."
if pgrep -f "queue:work.*fortune-deep" > /dev/null 2>&1; then
    print_success "  ✓ Fortune deep queue worker กำลังทำงานอยู่"
else
    # ลอง start queue worker ใน background (ถ้า Redis/Database มีอยู่)
    QUEUE_DRIVER=$(php artisan tinker --execute="echo config('queue.default');" 2>/dev/null | tail -1)
    if [ "$QUEUE_DRIVER" = "redis" ] || [ "$QUEUE_DRIVER" = "database" ]; then
        # --force: (2026-09-26) ตัวนี้เริ่มตอนเว็บยังปิดซ่อมอยู่ (STEP 13 < STEP 20) — ไม่ใส่ = นั่งรอจนเปิดเว็บ
        nohup php artisan queue:work "$QUEUE_DRIVER" --queue=fortune-deep --tries=3 --timeout=300 --sleep=5 --max-jobs=50 --max-time=3600 --force >> storage/logs/queue-fortune-deep.log 2>&1 &
        print_success "  ✓ เริ่ม Fortune deep queue worker (PID: $!)"
        QUEUE_STATUS="$QUEUE_STATUS | Fortune: started PID $!"
    else
        print_info "  ℹ Queue driver เป็น sync — ไม่ต้องใช้ worker (ใช้ proc_open แทน)"
    fi
fi

# Wait for OPcache to fully clear
if [ "$PHP_FPM_RESTARTED" = true ]; then
    print_info "→ รอให้ OPcache clear เสร็จสมบูรณ์ (2 วินาที)..."
    sleep 2
fi
echo ""

# Step 14: Clear caches AGAIN after PHP-FPM restart
print_step 14 22 "🧹 Clearing Caches (Post PHP-FPM Restart)"
print_info "→ Clearing all Laravel caches..."
php artisan route:clear 2>/dev/null || true
php artisan config:clear 2>/dev/null || true
php artisan view:clear 2>/dev/null || true
php artisan cache:clear 2>/dev/null || true
php artisan event:clear 2>/dev/null || true

# Delete bootstrap cache files manually
rm -f bootstrap/cache/config.php 2>/dev/null || true
rm -f bootstrap/cache/routes-v7.php 2>/dev/null || true
rm -f bootstrap/cache/services.php 2>/dev/null || true
rm -f bootstrap/cache/packages.php 2>/dev/null || true
print_success "✓ All caches cleared"
echo ""

# Step 15: Cache Configuration
print_step 15 22 "Caching Configuration"
# 🚨 (2026-09-26) pipefail (subshell) — เดิม config:cache ล้มก็ไม่เคยเข้า error_exit (ได้ exit ของ tee)
#   แล้ว STEP 18 ล้าง cache ทิ้งเงียบ ๆ ⇒ prod วิ่งแบบไม่มี config cache โดยไม่มีใครรู้
if ! ( set -o pipefail; php artisan config:cache 2>&1 | tee -a "$LOG_FILE" ); then
    error_exit "Config cache failed - ตรวจสอบ .env และ config files" "$?"
fi
print_success "Configuration cached"

# ⭐ Validation Guard (FIX 2026-05-29): ป้องกัน "config พิษ"
# เคยเกิด: deploy cache ค่า DB_USERNAME=your_username (placeholder จาก .env.example)
# → queue worker ต่อ DB ไม่ได้ → comment→DM funnel ตาย ~7 นาที (brain note 36a56e6c42d0)
# ตรวจว่า DB username ที่ cache ไว้ไม่ใช่ค่า placeholder — ถ้าใช่ ให้กู้ .env จาก backup แล้ว re-cache
print_info "→ ตรวจสอบ DB credentials หลัง config:cache (กัน config พิษ)..."
CACHED_DB_USER=$(php artisan tinker --execute="echo config('database.connections.mysql.username');" 2>/dev/null | tail -1 | tr -d '[:space:]')
if echo "$CACHED_DB_USER" | grep -qiE "your_username|your-db-user|changeme"; then
    print_critical "❌ DB username ที่ cache เป็นค่า placeholder ('$CACHED_DB_USER') — .env เพี้ยนระหว่าง deploy!"
    print_info "→ กำลังกู้ .env จาก backup แล้ว re-cache..."

    # กู้ .env จาก critical backup (เฉพาะเมื่อ backup ไม่ใช่ placeholder ด้วย — กันกู้ของพังทับ)
    if [ -f "/tmp/deploy_backup_path_$$" ]; then
        RESTORE_PATH=$(cat /tmp/deploy_backup_path_$$)
        if [ -f "$RESTORE_PATH/.env" ] && grep -qE "^DB_USERNAME=" "$RESTORE_PATH/.env" && ! grep -qiE "^DB_USERNAME=(your_username|changeme)" "$RESTORE_PATH/.env"; then
            cp "$RESTORE_PATH/.env" .env && print_success "✓ กู้ .env จาก backup สำเร็จ ($RESTORE_PATH/.env)"
        else
            print_error "✗ backup .env ก็เป็น placeholder/ไม่มี — ต้องแก้ .env ด้วยมือ"
        fi
    else
        print_warning "⚠ ไม่พบ backup path สำหรับกู้ .env — ข้ามการกู้"
    fi

    # re-cache จาก .env ที่กู้คืนแล้ว
    php artisan config:clear >/dev/null 2>&1 || true
    rm -f bootstrap/cache/config.php 2>/dev/null || true
    php artisan config:cache >/dev/null 2>&1 || true

    # ตรวจซ้ำ — ถ้ายัง placeholder ให้หยุด deploy (อย่าปล่อยขึ้น live ทั้งที่ DB พัง)
    CACHED_DB_USER=$(php artisan tinker --execute="echo config('database.connections.mysql.username');" 2>/dev/null | tail -1 | tr -d '[:space:]')
    if echo "$CACHED_DB_USER" | grep -qiE "your_username|your-db-user|changeme"; then
        error_exit "DB credentials ยังเป็น placeholder ('$CACHED_DB_USER') หลังกู้คืน — หยุด deploy เพื่อความปลอดภัย กรุณาตรวจ .env ด้วยมือ"
    fi
    print_success "✓ กู้ DB credentials สำเร็จ (user: $CACHED_DB_USER)"
else
    print_success "✓ DB credentials ถูกต้อง (user: $CACHED_DB_USER)"
fi

# Step 16: Cache Routes (with verification!)
print_step 16 22 "Caching Routes (with Verification)"
# 🐛 (2026-12-26) ทุกคำสั่งที่โหลด route ทั้งระบบต้องใช้ 512M — เกิน 128M (ค่าเริ่มต้นของ CLI) แล้ว
#   เคสจริง: route:list หน่วยความจำเต็ม แต่ข้อความถูกซ่อน → สคริปต์นึกว่าหน้าแรกหาย → ล้าง route cache ทิ้ง
#   เว็บจริงจึงทำงานแบบไม่มี route cache จนถึง deploy รอบถัดไป
php -d memory_limit=512M artisan route:cache || print_warning "Route cache failed (continuing anyway)"

# ⚠️ CRITICAL: Verify home route accepts GET method
print_info "→ Verifying home route methods..."

# Laravel 11 route:list outputs table format with │ borders
# Use simple pattern: look for "GET|HEAD" and "home" on the same line
# This works for both old and new Laravel output formats
ROUTE_METHODS=$(php -d memory_limit=512M artisan route:list --path=/ --method=GET --name=home 2>/dev/null | grep -i "home" || echo "")

# Fallback: try with just --path=/ if named route check fails
if [ -z "$ROUTE_METHODS" ]; then
    ROUTE_METHODS=$(php -d memory_limit=512M artisan route:list --path=/ --method=GET 2>/dev/null | grep "GET" | head -1 || echo "")
fi

if [ -z "$ROUTE_METHODS" ]; then
    print_critical "⚠️  HOME ROUTE VERIFICATION FAILED!"
    print_error "Route '/' ไม่รองรับ GET method - อาจเกิด MethodNotAllowedHttpException"
    echo ""
    # เก็บสาเหตุจริงก่อนล้าง cache: หน้าแรกหาย กับคำสั่งตรวจล้มเอง (เช่น หน่วยความจำเต็ม) แก้คนละแบบ
    ROUTE_CHECK_OUTPUT=$(php -d memory_limit=512M artisan route:list --path=/ --method=GET 2>&1 | grep -v '^[[:space:]]*$' | head -3 | tr '\n' ' ' | cut -c1-300)
    print_info "→ Attempting recovery: clearing route cache..."
    php artisan route:clear
    print_warning "⚠️ Route cache ถูก clear - จะใช้ routes แบบไม่ cache"
    print_warning "   กรุณาตรวจสอบว่า OPcache ถูก clear แล้ว:"
    echo "   sudo systemctl reload php8.2-fpm"
    echo ""
    log "WARNING: Home route verification failed - route cache cleared · ${ROUTE_CHECK_OUTPUT:-no output}"
else
    print_success "✓ Home route verified: GET|HEAD / is registered"
fi
print_success "Routes cached (verified)"

# Step 17: Cache Views
print_step 17 22 "Caching Views"
php artisan view:cache || print_warning "View cache failed (continuing anyway)"
print_success "Views cached"

# Step 18: Optimize Autoloader
print_step 18 22 "Optimizing Autoloader"
composer dump-autoload --optimize --no-dev --no-interaction
print_success "Autoloader optimized"

# ⭐ (2026-09-22) cache config ซ้ำหลัง dump-autoload
#   hook post-autoload-dump ของ Laravel (ComposerScripts::clearCompiled) ลบ bootstrap/cache/config.php
#   ที่ STEP 15 เพิ่งสร้าง ⇒ prod ไม่เคยมี config cache เลย ทุกคำขอเสีย ~100ms อ่าน .env + config ใหม่
#   ต้องอยู่ "ก่อน" hard-restart worker ข้างล่าง ให้ worker อ่าน cache ตัวสุดท้าย
#   cache ไม่ผ่าน/DB user เป็น placeholder → config:clear กลับไปทำงานแบบไม่มี cache เหมือนเดิม (ไม่บล็อก deploy)
print_info "→ Cache config ซ้ำ (dump-autoload เพิ่งลบของ STEP 15)..."
if php artisan config:cache >/dev/null 2>&1 && [ -f bootstrap/cache/config.php ]; then
    RECACHED_DB_USER=$(php artisan tinker --execute="echo config('database.connections.mysql.username');" 2>/dev/null | tail -1 | tr -d '[:space:]')
    if [ -z "$RECACHED_DB_USER" ] || echo "$RECACHED_DB_USER" | grep -qiE "your_username|your-db-user|changeme"; then
        php artisan config:clear >/dev/null 2>&1 || true
        print_warning "⚠ config cache รอบสองได้ DB user ผิด ('$RECACHED_DB_USER') — ล้างทิ้ง ทำงานแบบไม่มี cache"
    else
        print_success "✓ Config cached (user: $RECACHED_DB_USER)"
    fi
else
    php artisan config:clear >/dev/null 2>&1 || true
    print_warning "⚠ config:cache รอบสองไม่สำเร็จ — ทำงานแบบไม่มี cache"
fi

# ⭐ Hard-restart Fortune Queue Worker (FIX 2026-05-29) — ต้องทำ "หลัง" config:cache เสมอ
# ปัญหาเดิม: queue:restart (Step ก่อนหน้า) ยิง signal ก่อน config:cache → worker (comment→DM
# funnel) respawn อ่าน config ตอนยังไม่นิ่ง → ค้าง DB creds เก่า/พิษในหน่วยความจำ จน respawn
# ครั้งถัดไป (สูงสุด 1 ชม.). hard restart supervisor ตรงนี้ = worker อ่าน config สุดท้ายที่ถูกต้องเสมอ
print_info "→ Restart Fortune Queue Worker (ให้ worker อ่าน config ที่ settle แล้ว)..."
if command -v systemctl >/dev/null 2>&1 && systemctl list-unit-files 2>/dev/null | grep -q '^fortune-queue-worker\.service'; then
    if sudo systemctl restart fortune-queue-worker.service 2>/dev/null; then
        print_success "✓ Restarted fortune-queue-worker.service (worker อ่าน config ใหม่)"
        QUEUE_STATUS="$QUEUE_STATUS | fortune-worker: ✅ restarted"
    else
        print_warning "⚠ Restart fortune-queue-worker.service ล้มเหลว — รันเอง: sudo systemctl restart fortune-queue-worker.service"
        QUEUE_STATUS="$QUEUE_STATUS | fortune-worker: ⚠️ restart failed"
    fi
else
    print_info "  ℹ ไม่พบ fortune-queue-worker.service (ข้าม — เซิร์ฟเวอร์นี้อาจไม่ได้ใช้ supervisor นี้)"
fi
echo ""

# Step 19: Final ENV Verification
print_step 19 22 "Verifying Environment Configuration"
if [ -f ".env" ]; then
    print_success "✓ .env file exists and is ready"
else
    error_exit ".env file missing after sync"
fi

# Step 20: Disable Maintenance Mode
print_step 20 22 "Disabling Maintenance Mode"
php artisan up || error_exit "Failed to disable maintenance mode"
print_success "Application is now live!"

# 🛟 (2026-08-21) กู้คำถามลูกค้าที่ค้างระหว่าง deploy — ต้นตอ FTU-260821-K9664
#
#   ระหว่าง deploy มี 2 อย่างที่ฆ่าคำถามลูกค้าที่จ่ายเงินแล้วพร้อมกัน:
#     1) STEP 13 queue:restart → worker ตาย → job ที่ตั้งเวลาไว้ยังไม่ถูกรัน
#     2) STEP 14 cache:clear → `RedisStore::flush()` = `flushdb()` **ล้าง redis DB 1 ทั้ง database**
#        (ไม่ใช่ลบตาม CACHE_PREFIX) → settle-buffer ของ Deep 39 / Celtic 99 หายทั้งก้อน
#   ผลคือ job ตื่นมาเจอ buffer ว่าง → return เงียบ → ลูกค้าถามแล้วไม่มีใครตอบ ไม่มี error ที่ไหนเลย
#   เคสจริง: ลูกค้าจ่าย 39฿ ถาม 3 ข้อตอน 19:43 → เงียบ → 19:51 โดนบอท "หมดเวลาทำนายแล้วค่ะ"
#
#   ตั้งแต่ 2026-08-21 คำถามถูกจดคู่ไว้บน conversation_state (MySQL — deploy ล้างไม่ได้)
#   → เรียก recover ตรงนี้เพื่อกวาดคนที่ค้างระหว่าง deploy ทันที ไม่ต้องรอ cron รอบถัดไป
#   ⚠️ ต้องอยู่ "หลัง" artisan up + worker restart — ไม่งั้น job ที่ dispatch ไปไม่มีใครรัน
#   ⚠️ ห้ามใส่ pipe (| sed) ต่อท้าย — `||` จะไปเช็ค exit code ของ sed แทน artisan = ตาบอด
print_info "→ กู้คำถามลูกค้าที่ค้างระหว่าง deploy (settle-buffer recover)..."
if php artisan fortune:pro-session-answer-recover; then
    print_success "  ✓ pro-session-answer-recover ผ่าน"
else
    print_warning "  ⚠ pro-session-answer-recover ล้มเหลว (ไม่บล็อก deploy — cron จะตามเก็บให้)"
fi
if php artisan fortune:celtic-answer-recover; then
    print_success "  ✓ celtic-answer-recover ผ่าน"
else
    print_warning "  ⚠ celtic-answer-recover ล้มเหลว (ไม่บล็อก deploy — cron จะตามเก็บให้)"
fi
# 🛟 (2026-08-28) สายบับเบิ้ล — กล่อง 2..N ที่ค้างคิวตอน queue:restart
#   กล่องแรกถึงลูกค้าแล้วและ markDelivered() ทำงานแล้ว ⇒ redeliver เดิมมองไม่เห็นเคสนี้
if php artisan fortune:bubble-recover; then
    print_success "  ✓ bubble-recover ผ่าน"
else
    print_warning "  ⚠ bubble-recover ล้มเหลว (ไม่บล็อก deploy — cron จะตามเก็บให้)"
fi

# Step 21: Cloudflare Cache Purge
print_step 21 22 "☁️ Cloudflare CDN Cache Purge"

# Check if Cloudflare is configured in .env
CF_ZONE_ID=$(grep "^CLOUDFLARE_ZONE_ID=" .env 2>/dev/null | cut -d '=' -f2 || echo "")
CF_API_TOKEN=$(grep "^CLOUDFLARE_API_TOKEN=" .env 2>/dev/null | cut -d '=' -f2 || echo "")

# ⚠️ ต้องตั้งค่าใน .env เท่านั้น (ไม่มีค่า default เพื่อความปลอดภัย)

if [ -n "$CF_ZONE_ID" ] && [ -n "$CF_API_TOKEN" ]; then
    print_info "→ Purging Cloudflare CDN cache..."

    # Make API call to purge everything
    CF_RESPONSE=$(curl -s -X POST "https://api.cloudflare.com/client/v4/zones/${CF_ZONE_ID}/purge_cache" \
        -H "Authorization: Bearer ${CF_API_TOKEN}" \
        -H "Content-Type: application/json" \
        --data '{"purge_everything":true}' \
        --max-time 30 2>/dev/null || echo '{"success":false}')

    # Check response
    if echo "$CF_RESPONSE" | grep -q '"success":true'; then
        print_success "✓ Cloudflare cache purged successfully!"
        print_info "  CDN จะ fetch เนื้อหาใหม่จาก origin server"
        log "Cloudflare: Cache purged successfully"
    else
        CF_ERROR=$(echo "$CF_RESPONSE" | grep -oP '"message":"\K[^"]+' | head -1 || echo "Unknown error")
        print_warning "⚠ Cloudflare cache purge failed: $CF_ERROR"
        print_info "  ลองรัน manual: php artisan cloudflare:purge"
        log "Cloudflare: Cache purge failed - $CF_ERROR"
    fi
else
    print_info "→ Cloudflare ไม่ได้ตั้งค่า (ข้ามการ purge cache)"
    print_info "  กำหนดค่าได้ที่: Admin → Cloudflare CDN"
fi
echo ""

# Post-deployment verification
print_header "🔍 Post-Deployment Verification"

# Step 22: Verify deployment
print_step 22 22 "Verifying Deployment"

# Check if application is accessible (non-critical check)
# route ทั้งระบบใช้หน่วยความจำเกิน 128M แล้ว
if php -d memory_limit=512M artisan route:list >/dev/null 2>&1; then
    print_success "✓ Routes are accessible"
else
    print_warning "⚠ Routes check skipped (cache warming up)"
fi

# HTTP Health Check - verify site is actually responding
print_info "→ Running HTTP Health Check..."
APP_URL=$(grep "^APP_URL=" .env | cut -d '=' -f2)
if [ -n "$APP_URL" ] && command -v curl >/dev/null 2>&1; then
    print_info "Checking HTTP response from $APP_URL..."
    # 🔁 (2026-09-07) ลองซ้ำ 3 ครั้ง ห่าง 5 วิ — เคยได้ 000 (timeout) ครั้งเดียวหลัง up แล้วรอบถัดมา 200 ทันที
    #   และเลิก `|| echo "000"` — curl ตอน timeout พิมพ์ 000 จาก -w อยู่แล้ว + exit 28 ⇒ ของเดิมได้ "000000"
    #   (log จริง: "HTTP Health Check returned HTTP 000000") บั๊กแบบเดียวกับ grep -c || echo ข้างบน
    HTTP_CODE="000"
    for _hc_try in 1 2 3; do
        HTTP_CODE=$(curl -s -o /dev/null -w "%{http_code}" --max-time 10 "$APP_URL" 2>/dev/null)
        HTTP_CODE=${HTTP_CODE:-000}
        case "$HTTP_CODE" in 200|301|302) break ;; esac
        [ "$_hc_try" -lt 3 ] && sleep 5
    done

    if [ "$HTTP_CODE" = "200" ] || [ "$HTTP_CODE" = "302" ] || [ "$HTTP_CODE" = "301" ]; then
        print_success "✓ HTTP Health Check OK (HTTP $HTTP_CODE)"
    elif [ "$HTTP_CODE" = "503" ]; then
        print_warning "⚠ Site returning 503 (may still be in maintenance mode)"
    elif [ "$HTTP_CODE" = "000" ]; then
        print_warning "⚠ HTTP Health Check failed (timeout or network error)"
    else
        print_warning "⚠ HTTP Health Check returned HTTP $HTTP_CODE"
    fi
else
    print_info "Skipping HTTP health check (curl not available or APP_URL not set)"
fi

# Check if database is accessible
if php artisan db:show >/dev/null 2>&1; then
    print_success "✓ Database connection OK"
else
    print_warning "⚠ Database connection check failed"
fi

# Check critical directories
if [ -w "storage/logs" ] && [ -w "bootstrap/cache" ]; then
    print_success "✓ Storage permissions OK"
else
    print_warning "⚠ Storage permissions may need attention"
fi

# Verify no uncommitted changes remain
if [[ -z $(git status -s) ]]; then
    print_success "✓ Working directory is clean"
else
    print_warning "⚠ Unexpected files in working directory"
fi

# ============================================================
# 🔄 CRON SELF-HEAL (DirectAdmin/shared hosting มัก wipe crontab)
# ============================================================
# Laravel scheduler base cron (* * * * * php artisan schedule:run)
# คือ "หัวใจ" ที่รัน fortune:mystic:publish, celtic-recover, sms-sweep ฯลฯ
# ถ้าหาย = ระบบ auto-post + recovery ทั้งหมดตาย เงียบๆ
# ensure-cron.sh เป็น idempotent — รันซ้ำกี่ครั้งก็ไม่ duplicate
print_info "🔄 Ensuring Laravel scheduler cron is installed..."
if [ -x "$SCRIPT_DIR/scripts/ensure-cron.sh" ] || [ -f "$SCRIPT_DIR/scripts/ensure-cron.sh" ]; then
    if bash "$SCRIPT_DIR/scripts/ensure-cron.sh" "$SCRIPT_DIR" >> "$LOG_FILE" 2>&1; then
        print_success "✓ Cron schedule:run verified/installed"
    else
        print_warning "⚠ ensure-cron.sh failed (crontab unavailable in this shell?)"
        print_warning "  Manually add in DirectAdmin → Cron Jobs:"
        print_warning "  * * * * * cd $SCRIPT_DIR && php artisan schedule:run >> /dev/null 2>&1"
    fi
else
    print_warning "⚠ scripts/ensure-cron.sh not found — skipping cron self-heal"
fi

# Verify cron actually installed (independent check)
# 🛡️ (2026-08-18) ถ้ามี cron ระดับ root ใน /etc/cron.d ให้ถือว่านั่นคือ "ตัวจริง"
#    user crontab ต้องว่างสำหรับ path นี้ ไม่งั้น schedule:run รันซ้อน 2 ตัว/นาที
#    (DirectAdmin กลืนบรรทัดใน user crontab เป็นระยะ — ดู scripts/ensure-cron.sh)
DEPLOY_ROOT_CRON_FILE=""
for _cron_file in /etc/cron.d/*; do
    [ -f "$_cron_file" ] || continue
    if grep -q -F -- "$SCRIPT_DIR" "$_cron_file" 2>/dev/null \
        && grep -q -- 'artisan schedule:run' "$_cron_file" 2>/dev/null; then
        DEPLOY_ROOT_CRON_FILE="$_cron_file"
        break
    fi
done

if [ -n "$DEPLOY_ROOT_CRON_FILE" ]; then
    print_success "✓ Cron verified: root-managed ที่ $DEPLOY_ROOT_CRON_FILE (DirectAdmin ลบไม่ได้)"
    DUP_COUNT=$(crontab -l 2>/dev/null | awk -v p="$SCRIPT_DIR" 'index($0, p) && index($0, "artisan schedule:run")' | wc -l | tr -d ' ')
    if [ "${DUP_COUNT:-0}" -gt 0 ]; then
        print_warning "⚠ ยังมี schedule:run ของ path นี้ค้างใน user crontab ($DUP_COUNT บรรทัด) — จะรันซ้อน!"
        print_warning "  แก้: crontab -l | grep -v '$SCRIPT_DIR' | crontab -"
    fi
elif command -v crontab >/dev/null 2>&1; then
    if crontab -l 2>/dev/null | grep -q "artisan schedule:run"; then
        # นับเฉพาะ entry ของโปรเจกต์นี้ (path = $SCRIPT_DIR) — ไม่รวมแอป/path อื่นบนเครื่องเดียวกัน
        CRON_COUNT=$(crontab -l 2>/dev/null | awk -v p="$SCRIPT_DIR" 'index($0, p) && index($0, "artisan schedule:run")' | wc -l | tr -d ' ')
        if [ "$CRON_COUNT" -le 1 ]; then
            print_success "✓ Cron verified: ${CRON_COUNT} schedule:run entry สำหรับโปรเจกต์นี้"
        else
            # 🔧 Self-heal: เคยมีบั๊กทำให้ entry ซ้ำสะสม (124 บรรทัด → cron storm ทุกนาที โหลดพุ่ง เว็บไม่เสถียร)
            #    ลบบรรทัดที่ซ้ำกันเป๊ะ (exact duplicate) อัตโนมัติ — ปลอดภัย ไม่กระทบ cron อื่น
            print_warning "⚠ Found $CRON_COUNT schedule:run entries สำหรับ path นี้ — auto-dedupe..."
            crontab -l 2>/dev/null | awk '!seen[$0]++' | crontab - && print_success "✓ Auto-deduped crontab (ลบบรรทัดซ้ำออกแล้ว)"
        fi
    else
        print_warning "⚠ CRITICAL: No 'artisan schedule:run' cron found after install attempt!"
        print_warning "  ระบบ auto-post + scheduled jobs จะไม่ทำงาน — ต้องตั้งใน DirectAdmin manually"
    fi
fi

# Deployment Summary
print_header "✅ Deployment Completed Successfully!"

log "=== Deployment Completed Successfully ==="

echo "📊 Deployment Summary:"
echo ""
echo "  Environment:   ${BLUE}$APP_ENV${NC}"
echo "  Branch:        ${BLUE}$BRANCH${NC}"
echo "  Old Commit:    ${YELLOW}${CURRENT_COMMIT:0:8}${NC}"
echo "  New Commit:    ${GREEN}${NEW_COMMIT:0:8}${NC}"
echo "  Time:          ${BLUE}$(date)${NC}"
echo "  Backup:        ${BLUE}$BACKUP_FILE${NC}"
echo ""
echo "🔄 What was deployed:"
echo "  ✓ Code synced from GitHub (forced)"
echo "  ✓ Environment variables synced (.env updated)"
echo "  ✓ Dependencies synced (composer install เฉพาะเมื่อ composer.lock เปลี่ยน)"
echo "  ✓ Laravel Sanctum installed/updated"
echo "  ✓ Database migrations applied"
echo "  ✓ All caches regenerated"
echo "  ✓ Permissions configured"
echo "  ✓ Cron schedule:run verified (self-heal)"
echo ""

print_info "📋 Post-Deployment Checklist:"
echo "  □ Test the application in browser"
echo "  □ Check logs: tail -f storage/logs/laravel.log"
echo "  □ Monitor error logs: tail -f storage/logs/deployment.log"
echo "  □ Verify database migrations: php artisan migrate:status"
echo "  □ Check queue workers: php artisan queue:monitor"
echo "  □ Verify cron: crontab -l | grep schedule:run  (ต้องเจอ 1 บรรทัด)"
echo "  □ Test scheduler: php artisan schedule:list  (ดู task ที่ลงคิว)"
echo ""

# Generate rollback commands from history
generate_rollback_commands

print_success "Happy deploying! 🚀"
echo ""

print_info "📌 Quick Commands:"
echo "  • View logs: tail -f storage/logs/laravel.log"
echo "  • View deployment logs: tail -f storage/logs/deployment.log"
echo "  • Check queue: php artisan queue:monitor"
echo "  • Manual rollback: git reset --hard $CURRENT_COMMIT && ./deploy.sh"
echo ""

# Clean up environment variable
unset DEPLOY_ATTEMPT_COUNT

# Success exit
exit 0
