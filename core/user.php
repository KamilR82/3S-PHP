<?php

declare(strict_types = 1);

require_once('app.php');
App::Protect(__FILE__);

/*
interface iUser
{
	// Auth
	public static function Login(string $login, string $password): bool;
	public static function Logout(): void;
	public static function IsLoggedIn(): bool;

	// Helper
	public static function Director(string $pass_page, string $login_page = ''): void; //AuthGuard

	// User info
	public static function GetID(string $login = ''): ?int;
	public static function GetFullname(?int $id = null): string;

	// Password
	public static function PwdChange(string $new, string $old = ''): bool;
	public static function PwdRemove(int $id): bool;
	public static function PwdReset(int $id, string $new = ''): ?string;

	// Roles
	public static function AddRole(string $role): bool; //create role
	public static function DelRole(string $role): bool; //delete role

	public static function SetRole(string $role, int $id_user = 0): bool; //set role to user
	public static function RemRole(string $role, int $id_user = 0): bool; //remove role from user
	public static function HasRole(string $role, int $id_user = 0): bool; //has user role?

	// Permissions
	public static function AddPerm(string $perm): bool; //create permission
	public static function DelPerm(string $perm): bool; //delete permission

	public static function SetPerm(string $perm, string $role): bool; //set permission to role
	public static function RemPerm(string $perm, string $role): bool; //remove permission from role
	public static function HasPerm(string $perm, int $id_user = 0): bool; //has user permission?
}
*/

final class User extends Singleton
{
	private const TABLE = 'users';
	private const PWD_MIN = 6;

	private static ?int $id = null; //logged-in user ID
	private static string $fullname = '';

	protected function __construct()
	{
		//get user by session
		$query = "SELECT `id`, 
			COALESCE(
				NULLIF(TRIM(CONCAT_WS(' ', `firstname`, `lastname`)), ''),
				NULLIF(TRIM(`username`), ''),
				`email`
			) AS fullname 
		FROM :table WHERE session = :session LIMIT 1";
		MySQL::Execute($query, ['!table' => self::TABLE, 'session' => App::GetSession()]);
		if(MySQL::NumRows())
		{
			self::$id = intval(MySQL::GetResultValue('id'));
			self::$fullname = MySQL::GetResultValue('fullname');

			//set last activity
			$query = "UPDATE :table SET `activity` = NOW() WHERE `id` = :id LIMIT 1";
			MySQL::Execute($query, ['!table' => self::TABLE, 'id' => self::$id]);
		}
	}

	public static function Login(string $login, string $password): bool
	{
		self::Logout();

		if(Str::IsEmpty($login) || Str::IsEmpty($password)) return false; //empty credentials

		$id_user = self::GetID($login);
		if($id_user === null) return false; //user not found

		if(self::PwdVerify($id_user, $password)) {
			$query = "UPDATE :table SET `session` = :session WHERE `id` = :id_user LIMIT 1";
			MySQL::Execute($query, ['!table' => self::TABLE, 'session' => App::GetSession(), 'id_user' => $id_user]);
			App::Reload(); //login ok - reload page
			return true; //never
		}

		return false;
	}

	public static function IsLoggedIn(): bool
	{
		return self::$id !== null;
	}

	public static function Logout(): void
	{
		if(!self::IsLoggedIn()) return;

		$query = "UPDATE :table SET `activity` = NOW(), `session` = NULL WHERE `id` = :id LIMIT 1";
		MySQL::Execute($query, ['!table' => self::TABLE, 'id' => self::$id]);
		self::$id = null;
		self::$fullname = '';
		App::RemSession();
		App::Reload();
	}

	public static function GetID(string $login = ''): ?int
	{
		if($login === '') return self::$id;
		
		$query = "SELECT `id` FROM :table WHERE `email` = :login OR `username` = :login LIMIT 1";
		MySQL::Execute($query, ['!table' => self::TABLE, 'login' => $login]);
		return ($id = MySQL::GetResultValue('id')) !== null ? (int)$id : null;
	}

	public static function GetFullname(?int $id = null): string
	{
		if($id === null) return self::$fullname;

		$query = "SELECT TRIM(CONCAT_WS(' ', `firstname`, `lastname`)) AS fullname FROM :table WHERE `id` = :id LIMIT 1";
		MySQL::Execute($query, ['!table' => self::TABLE, 'id' => $id]);
		return MySQL::GetResultValue('fullname') ?? '';
	}

	public static function Director(string $pass_page, string $login_page = ''): void
	{
		if(self::IsLoggedIn()) { //is user logged in?
			if(App::IsPage($login_page)) App::Redirect($pass_page); //index.php -> redirect to home.php
		} else { //user not logged in
			if(!App::IsPage($login_page)) App::Redirect($login_page); //not index.php -> redirect to index.php
		}
	}

//Password

	private static function PwdVerify(int $id, string $password): bool
	{
		$query = "SELECT `password` FROM :table WHERE `id` = :id LIMIT 1";
		MySQL::Execute($query, ['!table' => self::TABLE, 'id' => $id]);
		$hash = MySQL::GetResultValue('password');
		if(($hash !== null) && password_verify($password, $hash))
		{
			if(password_needs_rehash($hash, PASSWORD_DEFAULT)) {
				$hash = password_hash($password, PASSWORD_DEFAULT);
				$query = "UPDATE :table SET `password` = :password WHERE `id` = :id LIMIT 1";
				MySQL::Execute($query, ['!table' => self::TABLE, 'password' => $hash, 'id' => $id]);
			}
			return true;
		}

		//somethings wrong
		sleep(1); //wait a second
		return false;
	}

	public static function PwdChange(string $new, string $old = ''): bool //change self password
	{
		if(!self::IsLoggedIn()) return false; //user not logged in
		if(mb_strlen($new) < self::PWD_MIN) return false; //too short

		$query = "SELECT `password` FROM :table WHERE `id` = :id LIMIT 1";
		MySQL::Execute($query, ['!table' => self::TABLE, 'id' => self::$id]);
		$hash = MySQL::GetResultValue('password');
		if($hash === null || password_verify($old, $hash)) //old pwd is not set in db or it will check it
		{
			$hash = password_hash($new, PASSWORD_DEFAULT); //hash new
			$query = "UPDATE :table SET `password` = :password WHERE `id` = :id LIMIT 1";
			MySQL::Execute($query, ['!table' => self::TABLE, 'password' => $hash, 'id' => self::$id]);
			if(MySQL::AffectedRows()) return true; //password changed
		}
		return false;
	}

	public static function PwdRemove(int $id): bool //block other user login
	{
		if($id < 2) return false; //no master admin
		if(!self::IsLoggedIn()) return false; //user not logged in
		if(!self::HasRole('admin')) return false; //user has no permission

		$query = "UPDATE :table SET `password` = NULL WHERE `id` = :id LIMIT 1";
		MySQL::Execute($query, ['!table' => self::TABLE, 'id' => self::$id]);
		if(MySQL::AffectedRows()) return true; //password removed

		return false;
	}

	public static function PwdReset(int $id, string $new = ''): ?string //change other user password
	{
		if(!self::PwdRemove($id)) return null;
		if(mb_strlen($new) < self::PWD_MIN) $new = strtolower(App::GetToken());
		if(!self::PwdChange($new)) return null;
		return $new; //return new password
	}

//Roles & Permissions
	private static ?bool $permissions = null; //installed?

	private static function Permissions(): bool
	{
		return self::$permissions ?? (self::$permissions = MySQL::TableExists('permissions', 'roles', 'user_role', 'role_perm')); //check only first time
	}

	public static function AddPerm(string $perm): bool
	{
		if($perm === '') return false; //permission name can not be empty
		if(!self::HasPermission('permissions')) return false; //not permission

		$query = "INSERT IGNORE INTO permissions (name) VALUES (:perm)"; //PRIMARY KEY (id), UNIQUE (name)
		MySQL::Execute($query, ['perm' => $perm]);
		return MySQL::AffectedRows() > 0;
	}

	public static function DelPerm(string $perm): bool
	{
		if($perm === '') return false; //permissions name can not be empty
		if(!self::HasPermission('permissions')) return false; //not permission

		$query = "SELECT `id` FROM permissions WHERE `name` = :perm LIMIT 1";
		MySQL::Execute($query, ['perm' => $perm]);
		$id_role = MySQL::GetResultValue('id');
		if($id_role === null) return false; //role does not exist
		
		MySQL::Transaction();

		$query = "DELETE FROM role_perm WHERE id_perm = :id_perm";
		MySQL::Execute($query, ['id_perm' => $id_perm]);

		$query = "DELETE FROM permissions WHERE id = :id_perm";
		MySQL::Execute($query, ['id_perm' => $id_perm]);
		
		return MySQL::Commit();
	}

	public static function AddRole(string $role): bool
	{
		if($role === '') return false; //role name can not be empty
		if(!self::HasPermission('roles')) return false; //not permission

		$query = "INSERT IGNORE INTO roles (name) VALUES (:role)"; //PRIMARY KEY (id), UNIQUE (name)
		MySQL::Execute($query, ['role' => $role]);
		return MySQL::AffectedRows() > 0;
	}

	public static function DelRole(string $role): bool
	{
		if($role === '') return false; //role name can not be empty
		if(!self::HasPermission('roles')) return false; //not permission

		$query = "SELECT `id` FROM roles WHERE `name` = :role LIMIT 1";
		MySQL::Execute($query, ['role' => $role]);
		$id_role = MySQL::GetResultValue('id');
		if($id_role === null) return false; //role does not exist
		
		MySQL::Transaction();

		$query = "DELETE FROM user_role WHERE id_role = :id_role";
		MySQL::Execute($query, ['id_role' => $id_role]);

		$query = "DELETE FROM roles WHERE id = :id_role";
		MySQL::Execute($query, ['id_role' => $id_role]);
		
		return MySQL::Commit();
	}

	public static function HasPerm(string $perm, int $id_user = 0): bool
	{
		if($id_user === 0) $id_user = self::$id; //user missing - set self
		if($id_user === 1) return true; //root - master admin - allow all

		if(!self::IsLoggedIn()) return false; //user is not logged in
		if(!self::Permissions()) return false; //permissions are not installed

		$query = "SELECT 1 FROM user_role AS ur
			JOIN role_perm AS rp ON ur.role_id = rp.role_id
			JOIN permissions AS p ON rp.perm_id = p.perm_id
			WHERE ur.id = :id_user AND p.name = :perm
			LIMIT 1"; //return one row or none
		MySQL::Execute($query, ['id_user' => $id_user, 'perm' => $perm]);
		return MySQL::NumRows() === 1; // > 0
	}

	public static function HasRole(string $role, int $id_user = 0): bool
	{
		if($id_user === 0) $id_user = self::$id; //user missing - set self
		if($id_user === 1) return true; //root - master admin - allow all

		if(!self::IsLoggedIn()) return false; //user is not logged in
		if(!self::Permissions()) return false; //permissions are not installed

		$query = "SELECT 1 FROM user_role AS ur
			JOIN roles AS r ON ur.role_id = r.role_id
			WHERE ur.id = :id_user AND r.name = :role
			LIMIT 1"; //return one row or none
		MySQL::Execute($query, ['id_user' => $id_user, 'role' => $role]);
		return MySQL::NumRows() === 1; // > 0
	}

	public static function SetRole(string $role, int $id_user = 0): bool
	{
		if(!self::HasPermission('role')) return false; //not permission
		if($id_user === 0) $id_user = self::$id;

		$query = "SELECT `id` FROM roles WHERE `name` = :role LIMIT 1";
		MySQL::Execute($query, ['role' => $role]);
		$id_role = MySQL::GetResultValue('id');
		if($id_role === null) return false; //role does not exist

		$query = "INSERT IGNORE INTO user_role (id_user, id_role) VALUES (:id_user, :id_role)"; //PRIMARY KEY (id_user, id_role)
		MySQL::Execute($query, ['id_user' => $id_user, 'id_role' => $id_role]);
		return MySQL::AffectedRows() > 0;
	}

	public static function RemRole(string $role, int $id_user = 0): bool
	{
		if(!self::HasPermission('role')) return false; //not permission
		if($id_user === 0) $id_user = self::$id;

		$query = "SELECT `id` FROM user_role WHERE `name` = ? LIMIT 1";
		MySQL::Execute($query, [$role]);
		$id_role = MySQL::GetResultValue('id');
		if($id_role === null) return false; //role does not exist

		$query = "DELETE FROM user_role WHERE id_user = :id_user AND id_role = :id_role";
		MySQL::Execute($query, ['id_user' => $id_user, 'id_role' => $id_role]);
		return MySQL::AffectedRows() > 0;
	}

	public static function SetPerm(string $perm, string $role): bool
	{
		if(!self::HasPermission('permission')) return false; //not permission

		$query = "SELECT `id` FROM roles WHERE `name` = :role LIMIT 1";
		MySQL::Execute($query, ['role' => $role]);
		$id_role = MySQL::GetResultValue('id');
		if($id_role === null) return false; //role does not exist

		$query = "SELECT `id` FROM permissions WHERE `name` = :perm LIMIT 1";
		MySQL::Execute($query, ['perm' => $perm]);
		$id_perm = MySQL::GetResultValue('id');
		if($id_perm === null) return false; //permission does not exist

		$query = "INSERT IGNORE INTO role_perm (id_role, id_perm) VALUES (:id_role, :id_perm)"; //PRIMARY KEY (id_role, id_perm)
		MySQL::Execute($query, ['id_role' => $id_role, 'id_perm' => $id_perm]);
		return MySQL::AffectedRows() > 0;
	}

	public static function RemPerm(string $perm, string $role): bool
	{
		if(!self::HasPermission('permission')) return false; //not permission

		$query = "SELECT `id` FROM roles WHERE `name` = :role LIMIT 1";
		MySQL::Execute($query, ['role' => $role]);
		$id_role = MySQL::GetResultValue('id');
		if($id_role === null) return false; //role does not exist

		$query = "SELECT `id` FROM permissions WHERE `name` = :perm LIMIT 1";
		MySQL::Execute($query, ['perm' => $perm]);
		$id_perm = MySQL::GetResultValue('id');
		if($id_perm === null) return false; //permission does not exist

		$query = "DELETE FROM role_perm WHERE id_role = :id_role AND id_perm = :id_perm";
		MySQL::Execute($query, ['id_role' => $id_role, 'id_perm' => $id_perm]);
		return MySQL::AffectedRows() > 0;
	}
}

User::Initialize();
