<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;

use App\Models\User;
use App\Models\Address;

class ProfileController extends Controller
{
    public function updateProfile(Request $request){

        $user = Auth::user();

        if(!$user){
            return response()->json(['error' => 'Unauthenticated'], 401);
        }

        // Безопасность (аудит 04.12.2026, C1): раньше здесь было
        // $user->update($request->all()) - любой авторизованный клиент
        // мог передать role=superadmin (role есть в $fillable User) и
        // получить доступ в веб-панель. Теперь - только белый список
        // полей профиля и валидация; role, password, is_blocked и
        // current_car_id отсюда не меняются (пароль - отдельным методом
        // updatePassword, роль - только из админки).
        $data = $request->validate([
            'first_name' => ['sometimes', 'nullable', 'string', 'max:255'],
            'last_name' => ['sometimes', 'nullable', 'string', 'max:255'],
            'phone' => ['sometimes', 'nullable', 'string', 'max:32'],
            'email' => ['sometimes', 'nullable', 'email', 'max:255',
                \Illuminate\Validation\Rule::unique('users', 'email')->ignore($user->id)],
        ]);

        $user->update($data);


        return response()->json([
            'status' => true,
            'user' => $user,
        ]);
        
    }

    public function updatePassword(Request $request){

        $user = Auth::user();

        if($user){
            
            $request->validate([
                'newPassword' => ['required', 'string', 'min:8', 'max:255'],
            ]);

            $user->password = Hash::make($request->input('newPassword'));
            $user->save();

            return response()->json([
                'status' => true,
                'user' => $user,
            ]);
        }else{
            // Если пользователь не аутентифицирован, возвращаем сообщение об ошибке
            return response()->json(['error' => 'Unauthenticated'], 401);
        }
    }

    public function deleteProfile(Request $request)
    {

        $user = Auth::user();

        if($user){
            try {
                // Удаление пользователя
                $user->delete();
        
                // Завершение сессии
                auth()->logout();
        
                return response()->json([
                    'status' => true,
                ]);
            } catch (\Exception $e) {
                return response()->json([
                    'status' => false,
                ]);
            }
        }else{
            return response()->json(['error' => 'Unauthenticated'], 401);
        }
    }


}
