<?php
namespace App\Http\Controllers\Api;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\Member;
use App\Models\Venue;
use App\Services\PhoneNumber;
use App\Services\ScheduleCache;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
class MemberController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json(['members' => Member::with(['customer','schedules'])->latest()->get()]);
    }
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'team_name' => ['required','string','max:100'],
            'customer_name' => ['required','string','max:100'],
            'customer_wa' => ['required','string','max:20'],
            'tier' => ['nullable','string','max:50'],
            'active_from' => ['required','date_format:Y-m-d'],
            'active_until' => ['required','date_format:Y-m-d','after_or_equal:active_from'],
            'schedule' => ['nullable','array'],
            'schedule.field_id' => ['required_with:schedule','integer','exists:fields,id'],
            'schedule.day_of_week' => ['required_with:schedule','integer','min:0','max:6'],
            'schedule.start_hour' => ['required_with:schedule','integer','min:0','max:23'],
            'schedule.end_hour' => ['required_with:schedule','integer','min:1','max:24'],
        ]);
        if (! PhoneNumber::isValid($data['customer_wa'])) {
            throw ValidationException::withMessages(['customer_wa' => 'Nomor WhatsApp tidak valid.']);
        }
        $venue = Venue::firstOrFail();
        $customer = Customer::firstOrCreate(
            ['venue_id'=>$venue->id,'phone_wa'=>PhoneNumber::normalize($data['customer_wa'])],
            ['name'=>$data['customer_name']]
        );
        $member = Member::create([
            'venue_id'=>$venue->id,'customer_id'=>$customer->id,'team_name'=>$data['team_name'],
            'tier'=>$data['tier']??null,'active_from'=>$data['active_from'],'active_until'=>$data['active_until'],
        ]);
        if (! empty($data['schedule'])) {
            $s = $data['schedule'];
            $conflict = \App\Models\MemberSchedule::where('field_id', $s['field_id'])
                ->where('day_of_week', $s['day_of_week'])
                ->where('valid_from','<=',$data['active_until'])->where('valid_until','>=',$data['active_from'])
                ->where('start_hour','<',$s['end_hour'])->where('end_hour','>',$s['start_hour'])->exists();
            if ($conflict) {
                $member->delete();
                throw ValidationException::withMessages(['schedule' => 'Jadwal rutin bentrok dengan member lain.']);
            }
            $member->schedules()->create([
                'field_id'=>$s['field_id'],'day_of_week'=>$s['day_of_week'],
                'start_hour'=>$s['start_hour'],'end_hour'=>$s['end_hour'],
                'valid_from'=>$data['active_from'],'valid_until'=>$data['active_until'],
            ]);
        }
        app(ScheduleCache::class)->bump($venue->id);
        AuditLog::record($venue->id, $request->user()->email, 'member.created', 'member', $member->id, null, ['team_name'=>$member->team_name]);
        return response()->json(['member' => $member->load(['customer','schedules'])], 201);
    }
    public function update(Request $request, Member $member): JsonResponse
    {
        $data = $request->validate([
            'team_name' => ['sometimes','string','max:100'],
            'customer_name' => ['sometimes','string','max:100'],
            'customer_wa' => ['sometimes','string','max:20'],
            'tier' => ['nullable','string','max:50'],
            'active_from' => ['sometimes','date_format:Y-m-d'],
            'active_until' => ['sometimes','date_format:Y-m-d'],
            'schedule' => ['sometimes','nullable','array'],
            'schedule.field_id' => ['required_with:schedule','integer','exists:fields,id'],
            'schedule.day_of_week' => ['required_with:schedule','integer','min:0','max:6'],
            'schedule.start_hour' => ['required_with:schedule','integer','min:0','max:23'],
            'schedule.end_hour' => ['required_with:schedule','integer','min:1','max:24'],
        ]);
        $activeFrom = $data['active_from'] ?? $member->active_from->toDateString();
        $activeUntil = $data['active_until'] ?? $member->active_until->toDateString();
        if ($activeUntil < $activeFrom) {
            throw ValidationException::withMessages(['active_until' => 'Tanggal akhir aktif tidak boleh sebelum tanggal mulai.']);
        }
        if (isset($data['customer_wa']) && ! PhoneNumber::isValid($data['customer_wa'])) {
            throw ValidationException::withMessages(['customer_wa' => 'Nomor WhatsApp tidak valid.']);
        }
        if (array_key_exists('schedule', $data) && ! empty($data['schedule'])) {
            $s = $data['schedule'];
            if ($s['end_hour'] <= $s['start_hour']) {
                throw ValidationException::withMessages(['schedule' => 'Jam selesai harus setelah jam mulai.']);
            }
            $conflict = \App\Models\MemberSchedule::where('field_id', $s['field_id'])
                ->where('day_of_week', $s['day_of_week'])
                ->where('member_id', '!=', $member->id)
                ->where('valid_from','<=',$activeUntil)->where('valid_until','>=',$activeFrom)
                ->where('start_hour','<',$s['end_hour'])->where('end_hour','>',$s['start_hour'])->exists();
            if ($conflict) {
                throw ValidationException::withMessages(['schedule' => 'Jadwal rutin bentrok dengan member lain.']);
            }
        }
        $before = $member->only(['team_name','tier','active_from','active_until']);
        $member->update(array_filter($data, fn ($k) => in_array($k, ['team_name','tier','active_from','active_until'], true), ARRAY_FILTER_USE_KEY));
        if (isset($data['customer_name']) || isset($data['customer_wa'])) {
            $customerData = [];
            if (isset($data['customer_name'])) $customerData['name'] = $data['customer_name'];
            if (isset($data['customer_wa'])) {
                $normalized = PhoneNumber::normalize($data['customer_wa']);
                $taken = Customer::where('venue_id', $member->venue_id)->where('phone_wa', $normalized)
                    ->where('id', '!=', $member->customer_id)->exists();
                if ($taken) {
                    throw ValidationException::withMessages(['customer_wa' => 'Nomor WhatsApp sudah dipakai pelanggan lain.']);
                }
                $customerData['phone_wa'] = $normalized;
            }
            $member->customer->update($customerData);
        }
        if (array_key_exists('schedule', $data)) {
            $member->schedules()->delete();
            if (! empty($data['schedule'])) {
                $s = $data['schedule'];
                $member->schedules()->create([
                    'field_id'=>$s['field_id'],'day_of_week'=>$s['day_of_week'],
                    'start_hour'=>$s['start_hour'],'end_hour'=>$s['end_hour'],
                    'valid_from'=>$activeFrom,'valid_until'=>$activeUntil,
                ]);
            }
        } elseif (isset($data['active_from']) || isset($data['active_until'])) {
            $member->schedules()->update(['valid_from' => $activeFrom, 'valid_until' => $activeUntil]);
        }
        app(ScheduleCache::class)->bump($member->venue_id);
        AuditLog::record($member->venue_id, $request->user()->email, 'member.updated', 'member', $member->id, $before, $member->only(['team_name','tier','active_from','active_until']));
        return response()->json(['member' => $member->fresh(['customer','schedules'])]);
    }
    public function destroy(Request $request, Member $member): JsonResponse
    {
        $member->delete();
        app(ScheduleCache::class)->bump($member->venue_id);
        AuditLog::record($member->venue_id, $request->user()->email, 'member.deleted', 'member', $member->id);
        return response()->json(['message' => 'Member dihapus.']);
    }
}
