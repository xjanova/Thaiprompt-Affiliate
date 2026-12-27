{{-- สิ่งที่ไม่สอดคล้องกันในบัญชี + วิธีแก้ (App\Support\MemberDirectory::issuesFor) --}}
@if($issues !== [])
    <div class="tr-alert is-warning">
        <i class="fas fa-triangle-exclamation" aria-hidden="true"></i>
        <div>
            @foreach($issues as $issue)
                <p><strong>{{ $issue['title'] }}</strong> — {{ $issue['fix'] }}</p>
            @endforeach
            @cannot('changeRole', $user)
                <p class="tr-hint">การเปลี่ยนบทบาททำได้เฉพาะ Super Admin</p>
            @endcannot
        </div>
    </div>
@endif
