var builder = WebApplication.CreateBuilder(args);
builder.Services.AddSingleton<OrderStore>();
var app = builder.Build();

app.MapGet("/products", (OrderStore store) => store.GetProducts());
app.MapGet("/orders", (OrderStore store) => store.GetOrders());
app.MapGet("/orders/{id:int}", (int id, OrderStore store) =>
    store.FindOrder(id) is Order order ? Results.Ok(order) : Results.NotFound());

app.MapPost("/orders", (CreateOrder request, OrderStore store) =>
{
    var result = store.Create(request);
    if (result.Order is null)
        return Results.BadRequest(new { error = result.Error });

    return Results.Created($"/orders/{result.Order.Id}", result.Order);
});

app.Run();

public record Product(int Id, string Name, decimal Price, int Stock);
public record CreateOrder(int ProductId, int Quantity);
public record Order(int Id, int ProductId, string ProductName, int Quantity, decimal UnitPrice)
{
    public decimal Total => Quantity * UnitPrice;
}

public sealed class OrderStore
{
    private readonly object gate = new();
    private readonly Dictionary<int, Product> products = new()
    {
        [1] = new(1, "Keyboard", 49.99m, 20),
        [2] = new(2, "Monitor", 249.99m, 10),
        [3] = new(3, "USB cable", 12.99m, 50)
    };
    private readonly Dictionary<int, Order> orders = new();
    private int nextId = 1;

    public Product[] GetProducts()
    {
        lock (gate) return products.Values.OrderBy(p => p.Id).ToArray();
    }

    public Order[] GetOrders()
    {
        lock (gate) return orders.Values.OrderBy(o => o.Id).ToArray();
    }

    public Order? FindOrder(int id)
    {
        lock (gate) return orders.GetValueOrDefault(id);
    }

    public (Order? Order, string? Error) Create(CreateOrder request)
    {
        lock (gate)
        {
            if (request.Quantity <= 0)
                return (null, "Quantity must be positive.");
            if (!products.TryGetValue(request.ProductId, out var product))
                return (null, "Product not found.");
            if (request.Quantity > product.Stock)
                return (null, "Insufficient stock.");

            var order = new Order(nextId++, product.Id, product.Name,
                request.Quantity, product.Price);
            products[product.Id] = product with { Stock = product.Stock - request.Quantity };
            orders.Add(order.Id, order);
            return (order, null);
        }
    }
}
