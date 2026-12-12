<?php
namespace App\Http\Controllers\Api;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\Member;
use App\Models\Venue;
use App\Services\PhoneNumber;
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
        AuditLog::record($venue->id, $request->user()->email, 'member.created', 'member', $member->id, null, ['team_name'=>$member->team_name]);
        return response()->json(['member' => $member->load(['customer','schedules'])], 201);
    }
    public function destroy(Request $request, Member $member): JsonResponse
    {
        $member->delete();
        AuditLog::record($member->venue_id, $request->user()->email, 'member.deleted', 'member', $member->id);
        return response()->json(['message' => 'Member dihapus.']);
    }
}
