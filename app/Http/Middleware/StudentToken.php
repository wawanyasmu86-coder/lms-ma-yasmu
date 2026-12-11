<?php

namespace App\Http\Middleware;

use App\Models\Student;
use App\Models\StudentDevice;
use Closure;
use Illuminate\Http\Request;

class StudentToken
{
    public function handle(Request $request, Closure $next)
    {
        $token = $request->bearerToken();
        abort_unless(is_string($token) && preg_match('/^[a-f0-9]{64}$/D', $token), 401);
        $device = StudentDevice::where('token_hash', hash('sha256',$token))->first();
        abort_unless($device, 401);
        $student = Student::with(['user','classroom.schoolYear'])->findOrFail($device->student_id);
        abort_unless($student->user->active && $student->classroom->schoolYear->active, 403);
        $request->attributes->set('student', $student);
        $request->attributes->set('student_device', $device->id);
        return $next($request);
    }
}
