import { Injectable } from '@angular/core';
import { HttpClient, HttpHeaders } from '@angular/common/http';
import { Observable } from 'rxjs';

export interface User { id: number; name: string; email: string; phone: string; role: string }
export interface AuthResponse { access_token: string; refresh_token: string; user: User }
export interface OrderItem { product_id: number; product_name?: string; quantity: number; unit_price?: number; subtotal?: number }
export interface Order { id: number; order_number: string; client_id: number; restaurant_id: number; status: string; subtotal: number; total: number; items?: OrderItem[] }

@Injectable({ providedIn: 'root' })
export class ApiService {
  base = 'http://localhost:8001';

  constructor(private http: HttpClient) {}

  private authHeaders(token?: string): { headers: HttpHeaders } {
    const headers = new HttpHeaders({ 'Accept': 'application/json' });
    return token ? { headers: headers.set('Authorization', 'Bearer ' + token) } : { headers };
  }

  // Auth
  register(payload: { name: string; email: string; phone: string; password: string }): Observable<any> {
    return this.http.post<any>(this.base + '/api/auth/register', payload);
  }

  login(identifier: string, password: string): Observable<any> {
    return this.http.post<any>(this.base + '/api/auth/login', { identifier, password });
  }

  refresh(refresh_token: string): Observable<any> {
    return this.http.post<any>(this.base + '/api/auth/refresh', { refresh_token });
  }

  me(token: string): Observable<any> {
    return this.http.get<any>(this.base + '/api/me', this.authHeaders(token));
  }

  // Orders
  listOrders(token: string): Observable<any> {
    return this.http.get<any>(this.base + '/api/orders', this.authHeaders(token));
  }

  createOrder(token: string, payload: any): Observable<any> {
    return this.http.post<any>(this.base + '/api/orders', payload, this.authHeaders(token));
  }

  getOrder(token: string, id: number): Observable<any> {
    return this.http.get<any>(`${this.base}/api/orders/${id}`, this.authHeaders(token));
  }

  updateOrderStatus(token: string, id: number, status: string): Observable<any> {
    return this.http.put<any>(`${this.base}/api/orders/${id}/status`, { status }, this.authHeaders(token));
  }

  // Restaurant flows
  restaurantOrders(token: string): Observable<any> {
    return this.http.get<any>(this.base + '/api/restaurant/orders', this.authHeaders(token));
  }

  restaurantAccept(token: string, id: number): Observable<any> {
    return this.http.put<any>(`${this.base}/api/restaurant/orders/${id}/accept`, null, this.authHeaders(token));
  }

  restaurantReject(token: string, id: number, reason: string): Observable<any> {
    return this.http.put<any>(`${this.base}/api/restaurant/orders/${id}/reject`, { reason }, this.authHeaders(token));
  }

  restaurantPreparing(token: string, id: number): Observable<any> {
    return this.http.put<any>(`${this.base}/api/restaurant/orders/${id}/preparing`, null, this.authHeaders(token));
  }

  restaurantReady(token: string, id: number): Observable<any> {
    return this.http.put<any>(`${this.base}/api/restaurant/orders/${id}/ready`, null, this.authHeaders(token));
  }

  // Delivery flows
  availableDeliveries(token: string): Observable<any> {
    return this.http.get<any>(this.base + '/api/deliveries/available', this.authHeaders(token));
  }

  deliveryAccept(token: string, orderId: number): Observable<any> {
    return this.http.put<any>(`${this.base}/api/deliveries/${orderId}/accept`, null, this.authHeaders(token));
  }

  deliveryPickup(token: string, orderId: number): Observable<any> {
    return this.http.put<any>(`${this.base}/api/deliveries/${orderId}/pickup`, null, this.authHeaders(token));
  }

  deliveryLocation(token: string, orderId: number, lat: number, lng: number): Observable<any> {
    return this.http.put<any>(`${this.base}/api/deliveries/${orderId}/location`, { current_latitude: lat, current_longitude: lng }, this.authHeaders(token));
  }

  deliveryDelivered(token: string, orderId: number): Observable<any> {
    return this.http.put<any>(`${this.base}/api/deliveries/${orderId}/delivered`, null, this.authHeaders(token));
  }

}
