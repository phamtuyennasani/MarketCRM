export type PasswordDraft={current:string;password:string;confirmation:string};
export type PasswordField=keyof PasswordDraft;
export class PasswordFieldError extends Error{constructor(public field:PasswordField,message:string){super(message);}}
export function validatePasswordDraft(draft:PasswordDraft){
    if(!draft.current)throw new PasswordFieldError('current','Vui lòng nhập mật khẩu hiện tại.');
    const length=[...draft.password].length;
    if(length<12||length>255)throw new PasswordFieldError('password','Mật khẩu mới cần từ 12 đến 255 ký tự.');
    if(!draft.confirmation)throw new PasswordFieldError('confirmation','Vui lòng xác nhận mật khẩu mới.');
    if(draft.password!==draft.confirmation)throw new PasswordFieldError('confirmation','Xác nhận mật khẩu mới chưa khớp.');
    // Only form constraints. Authentication and credential changes require the backend.
}
